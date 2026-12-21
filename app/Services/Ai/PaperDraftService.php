<?php

namespace App\Services\Ai;

use App\Jobs\GeneratePaperDraftJob;
use App\Models\AiPaperDraft;
use App\Models\AiProvider;
use App\Models\Paper;
use App\Models\Question;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Exam\ExamRuleException;
use App\Services\Papers\PaperService;
use App\Services\Papers\QuestionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * AI paper drafts: request → generate (queue) → a person reviews → add to a draft paper.
 * Papers and questions are written through PaperService and QuestionService, so the same rules,
 * sanitising and audit entries apply as for papers made by hand.
 */
class PaperDraftService
{
    public function __construct(private QuestionGenerator $generator, private PaperService $papers, private QuestionService $questions, private AuditLogger $audit) {}

    /** @param  array<string, mixed>  $parameters  see PaperGenerationRequest::parameters() */
    public function request(AiProvider $provider, string $prompt, array $parameters, ?Paper $target, User $by): AiPaperDraft
    {
        if ($target) {
            $this->papers->assertEditable($target);
        }
        $draft = AiPaperDraft::create([
            'user_id' => $by->id, 'paper_id' => $target?->id, 'ai_provider_id' => $provider->id, 'model' => $provider->default_model,
            'status' => AiPaperDraft::STATUS_QUEUED, 'prompt' => $prompt, 'parameters' => $parameters,
            'question_count' => count(PaperBlueprint::slots($parameters)),
        ]);
        $this->audit->log('ai.paper_requested', $target, [], ['draft' => $draft->id, 'provider' => $provider->key, 'model' => $draft->model,
            'questions' => $draft->question_count], null, $by->id);
        GeneratePaperDraftJob::dispatch($draft->id);

        return $draft;
    }

    /** Ask again for the questions that are missing after a failure. */
    public function resume(AiPaperDraft $draft): void
    {
        if (! $draft->canContinue()) {
            throw new ExamRuleException('There is nothing left to generate for this draft.');
        }
        $draft->update(['status' => AiPaperDraft::STATUS_QUEUED, 'error' => null]);
        GeneratePaperDraftJob::dispatch($draft->id);
    }

    /** Called by the queue. */
    public function generate(int $draftId): void
    {
        // Claimed once: a job handed out twice (queue retry_after) must not generate twice.
        $claimed = AiPaperDraft::whereKey($draftId)->where('status', AiPaperDraft::STATUS_QUEUED)->update(['status' => AiPaperDraft::STATUS_PROCESSING]);
        if (! $claimed) {
            return;
        }
        try {
            $this->generator->run(AiPaperDraft::findOrFail($draftId));
            $this->finish($draftId, AiPaperDraft::STATUS_READY);
        } catch (AiException $e) {
            $this->finish($draftId, AiPaperDraft::STATUS_FAILED, $e->getMessage());
        }
    }

    /** Leaves drafts alone that were discarded while they were being generated. */
    public function finish(int $draftId, string $status, ?string $error = null): void
    {
        AiPaperDraft::whereKey($draftId)->whereIn('status', [AiPaperDraft::STATUS_QUEUED, AiPaperDraft::STATUS_PROCESSING])
            ->update(['status' => $status, 'error' => $error ? Str::limit($error, 490) : null, 'completed_at' => now()]);
    }

    /**
     * Add the chosen questions to the destination paper, or to a new draft paper.
     *
     * @param  list<int>  $slots
     */
    public function apply(AiPaperDraft $draft, array $slots, User $by): Paper
    {
        return DB::transaction(function () use ($draft, $slots, $by) {
            $draft = AiPaperDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if (! in_array($draft->status, [AiPaperDraft::STATUS_READY, AiPaperDraft::STATUS_FAILED], true)) {
                throw new ExamRuleException('These questions have already been added or discarded, or are still being generated.');
            }
            $chosen = collect($draft->questions ?? [])->whereIn('slot', $slots)->sortBy('slot');
            if ($chosen->isEmpty()) {
                throw new ExamRuleException('Select at least one question.');
            }

            if ($details = $draft->parameters['paper'] ?? null) {
                if (Paper::withTrashed()->where('code', $details['code'])->exists()) {
                    throw new ExamRuleException("Another paper has used the code \"{$details['code']}\" in the meantime. Choose a different code.");
                }
                $paper = $this->papers->create($details, $by);
            } else {
                $paper = Paper::whereKey($draft->paper_id)->lockForUpdate()->first()
                    ?? throw new ExamRuleException('The paper these questions were generated for no longer exists.');
                $this->papers->assertEditable($paper);
            }

            // Sections are matched by title, as in the Excel import.
            $sections = $paper->sections()->get()->mapWithKeys(fn ($s) => [mb_strtolower($s->title) => $s->id])->all();
            foreach ($chosen as $q) {
                $section = $draft->parameters['sections'][$q['section']];
                $key = mb_strtolower((string) $section['title']);
                if ($key !== '') {
                    $sections[$key] ??= $this->papers->saveSection($paper, null, [
                        'title' => $section['title'], 'instructions' => $section['instructions'], 'pick_count' => $section['pick_count'],
                    ], $by)->id;
                }
                $this->questions->save($paper, null, [
                    'paper_section_id' => $sections[$key] ?? null, 'type' => $q['type'], 'body' => $q['body'], 'marks' => $q['marks'],
                    'negative_marks' => $q['negative_marks'], 'allow_partial_marks' => $q['type'] !== Question::TYPE_MCQ_SINGLE, 'expected_answer' => $q['expected_answer'],
                    'model_answer' => $q['model_answer'], 'marking_scheme' => $q['marking_scheme'],
                    'evaluation_criteria' => $q['evaluation_criteria'], 'explanation' => $q['explanation'],
                ], $q['options'], $by);
            }
            $draft->update(['status' => AiPaperDraft::STATUS_APPLIED, 'paper_id' => $paper->id]);
            $this->audit->log('paper.ai_generated', $paper, [], ['draft' => $draft->id, 'provider' => $draft->provider?->key,
                'model' => $draft->model, 'questions' => $chosen->count()], null, $by->id);

            return $paper;
        });
    }

    public function discard(AiPaperDraft $draft): void
    {
        if (in_array($draft->status, [AiPaperDraft::STATUS_APPLIED, AiPaperDraft::STATUS_DISCARDED], true)) {
            throw new ExamRuleException('These questions have already been added or discarded.');
        }
        $draft->update(['status' => AiPaperDraft::STATUS_DISCARDED]);
    }
}
