<?php

namespace App\Services\Papers;

use App\Models\Paper;
use App\Models\PaperSection;
use App\Models\Question;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Exam\ExamRuleException;
use App\Support\RichText;
use Illuminate\Support\Facades\DB;

/**
 * Paper lifecycle:  draft → under review → approved (locked) → archived.
 * Approved papers are immutable; changes are made in a new version (same code, version + 1).
 */
class PaperService
{
    public function __construct(private AuditLogger $audit, private PaperValidator $validator) {}

    public function assertEditable(Paper $paper): void
    {
        if ($paper->status !== Paper::STATUS_DRAFT) {
            throw new ExamRuleException('This paper is '.mb_strtolower(Paper::STATUSES[$paper->status] ?? $paper->status)
                .' and locked. '.($paper->status === Paper::STATUS_REVIEW ? 'Return it to draft to make changes.' : 'Create a new version to make changes.'));
        }
        if ($paper->hasDeliveredAttempts()) {
            throw new ExamRuleException('Candidates have already received questions from this paper. Create a new version instead.');
        }
    }

    public function create(array $data, User $by): Paper
    {
        $data['instructions'] = RichText::clean($data['instructions'] ?? null);
        $paper = Paper::create($data + ['status' => Paper::STATUS_DRAFT, 'version' => 1, 'created_by' => $by->id, 'updated_by' => $by->id]);
        $this->audit->log('paper.created', $paper, [], $paper->only(['code', 'title', 'total_marks']), null, $by->id);

        return $paper;
    }

    public function update(Paper $paper, array $data, User $by): Paper
    {
        $this->assertEditable($paper);
        if (array_key_exists('instructions', $data)) {
            $data['instructions'] = RichText::clean($data['instructions']);
        }
        $old = $paper->only(array_keys($data));
        $paper->fill($data)->forceFill(['updated_by' => $by->id])->save();
        [$o, $n] = AuditLogger::diff($old, $paper->only(array_keys($data)));
        if ($n) {
            $this->audit->log('paper.updated', $paper, $o, $n, null, $by->id);
        }

        return $paper;
    }

    public function touch(Paper $paper, User $by): void
    {
        $paper->forceFill(['updated_by' => $by->id, 'updated_at' => now()])->save();
    }

    // ------------------------------------------------------------------ sections

    public function saveSection(Paper $paper, ?PaperSection $section, array $data, User $by): PaperSection
    {
        $this->assertEditable($paper);
        $data['instructions'] = isset($data['instructions']) ? trim((string) $data['instructions']) ?: null : null;
        if ($section) {
            abort_unless($section->paper_id === $paper->id, 404);
            $section->update($data);
        } else {
            $data['sort_order'] = (int) $paper->sections()->max('sort_order') + 1;
            $section = $paper->sections()->create($data);
        }
        $this->touch($paper, $by);

        return $section;
    }

    public function deleteSection(Paper $paper, PaperSection $section, User $by): void
    {
        $this->assertEditable($paper);
        abort_unless($section->paper_id === $paper->id, 404);
        DB::transaction(function () use ($paper, $section, $by) {
            Question::where('paper_section_id', $section->id)->update(['paper_section_id' => null]);
            $section->delete();
            $this->touch($paper, $by);
        });
    }

    /** @param list<int> $ids section ids in the desired order */
    public function reorderSections(Paper $paper, array $ids, User $by): void
    {
        $this->assertEditable($paper);
        DB::transaction(function () use ($paper, $ids) {
            foreach (array_values($ids) as $i => $id) {
                PaperSection::where('paper_id', $paper->id)->whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });
        $this->touch($paper, $by);
    }

    // ------------------------------------------------------------------ question order

    /**
     * Move a question to a position (0-based) within a section (null = no section) and renumber.
     */
    public function moveQuestion(Paper $paper, Question $question, ?int $sectionId, int $position, User $by): void
    {
        $this->assertEditable($paper);
        abort_unless($question->paper_id === $paper->id, 404);
        if ($sectionId && ! $paper->sections()->whereKey($sectionId)->exists()) {
            abort(404);
        }
        DB::transaction(function () use ($paper, $question, $sectionId, $position) {
            $question->forceFill(['paper_section_id' => $sectionId])->save();
            $this->renumber($paper, $question, $sectionId, $position);
        });
        $this->touch($paper, $by);
    }

    /**
     * Renumber all questions in paper order (sections in order, unsectioned first). When $moved is
     * given, it is placed at $position inside its group.
     */
    public function renumber(Paper $paper, ?Question $moved = null, ?int $sectionId = null, ?int $position = null): void
    {
        $sections = $paper->sections()->pluck('id')->all();
        $all = Question::where('paper_id', $paper->id)->orderBy('sort_order')->orderBy('id')->get(['id', 'paper_section_id', 'sort_order']);
        $order = [];
        foreach (array_merge([null], $sections) as $sid) {
            $group = $all->filter(fn ($q) => $q->paper_section_id === $sid)->values();
            if ($moved && $sid === $sectionId) {
                $group = $group->reject(fn ($q) => $q->id === $moved->id)->values();
                $group->splice(max(0, min((int) $position, $group->count())), 0, [$moved]);
            }
            foreach ($group as $q) {
                $order[] = $q->id;
            }
        }
        foreach ($order as $i => $id) {
            Question::whereKey($id)->where('sort_order', '!=', $i + 1)->update(['sort_order' => $i + 1]);
        }
    }

    // ------------------------------------------------------------------ statistics

    /** Totals used by the paper details page and exports. */
    public function statistics(Paper $paper, $questions = null): array
    {
        $questions ??= $paper->questions()->get(['id', 'type', 'marks', 'negative_marks', 'paper_section_id']);
        $sections = $paper->relationLoaded('sections') ? $paper->sections : $paper->sections()->get();

        return [
            'count' => $questions->count(),
            'marks' => round((float) $questions->sum(fn ($q) => (float) $q->marks), 2),
            'obtainable' => $this->validator->maxMarks($paper, $questions, $sections),
            'by_type' => collect(Question::TYPES)->map(fn ($label, $type) => [
                'label' => $label,
                'count' => $questions->where('type', $type)->count(),
                'marks' => round((float) $questions->where('type', $type)->sum(fn ($q) => (float) $q->marks), 2),
            ])->filter(fn ($r) => $r['count'] > 0)->all(),
            'by_section' => $sections->map(fn ($s) => [
                'id' => $s->id, 'title' => $s->title, 'declared' => $s->total_marks, 'pick' => $s->pick_count,
                'count' => $questions->where('paper_section_id', $s->id)->count(),
                'marks' => round((float) $questions->where('paper_section_id', $s->id)->sum(fn ($q) => (float) $q->marks), 2),
            ])->prepend([
                'id' => null, 'title' => 'Without section', 'declared' => null, 'pick' => null,
                'count' => $questions->whereNull('paper_section_id')->count(),
                'marks' => round((float) $questions->whereNull('paper_section_id')->sum(fn ($q) => (float) $q->marks), 2),
            ])->filter(fn ($r) => $r['id'] !== null || $r['count'] > 0)->values()->all(),
        ];
    }

    // ------------------------------------------------------------------ workflow

    public function submit(Paper $paper, User $by): void
    {
        $this->assertEditable($paper);
        if ($errors = $this->validator->errors($paper)) {
            throw new ExamRuleException('The paper cannot be submitted yet. '.implode(' ', array_slice($errors, 0, 5)).(count($errors) > 5 ? ' …and '.(count($errors) - 5).' more.' : ''));
        }
        $paper->forceFill(['status' => Paper::STATUS_REVIEW, 'submitted_by' => $by->id, 'submitted_at' => now(), 'review_comment' => null])->save();
        $this->audit->log('paper.submitted', $paper, ['status' => Paper::STATUS_DRAFT], ['status' => Paper::STATUS_REVIEW], null, $by->id);
    }

    public function approve(Paper $paper, User $by, ?string $comment): void
    {
        if ($paper->status !== Paper::STATUS_REVIEW) {
            throw new ExamRuleException('Only papers under review can be approved.');
        }
        if ($errors = $this->validator->errors($paper)) {
            throw new ExamRuleException('The paper cannot be approved: '.implode(' ', array_slice($errors, 0, 5)));
        }
        $paper->forceFill(['status' => Paper::STATUS_APPROVED, 'approved_by' => $by->id, 'approved_at' => now(), 'review_comment' => $comment])->save();
        $this->audit->log('paper.approved', $paper, ['status' => Paper::STATUS_REVIEW], ['status' => Paper::STATUS_APPROVED], $comment, $by->id);
    }

    public function returnToDraft(Paper $paper, User $by, string $comment): void
    {
        if ($paper->status !== Paper::STATUS_REVIEW) {
            throw new ExamRuleException('Only papers under review can be returned to draft.');
        }
        $paper->forceFill(['status' => Paper::STATUS_DRAFT, 'review_comment' => $comment])->save();
        $this->audit->log('paper.returned', $paper, ['status' => Paper::STATUS_REVIEW], ['status' => Paper::STATUS_DRAFT], $comment, $by->id);
    }

    public function archive(Paper $paper, User $by): void
    {
        if (! in_array($paper->status, [Paper::STATUS_APPROVED, Paper::STATUS_DRAFT], true)) {
            throw new ExamRuleException('Only draft or approved papers can be archived.');
        }
        if ($paper->exams()->where('status', 'scheduled')->where('ends_at', '>', now())->exists()) {
            throw new ExamRuleException('The paper is used by an upcoming or running examination.');
        }
        $old = $paper->status;
        $paper->forceFill(['status' => Paper::STATUS_ARCHIVED])->save();
        $this->audit->log('paper.archived', $paper, ['status' => $old], ['status' => Paper::STATUS_ARCHIVED], null, $by->id);
    }

    /** Restore an archived paper: approved papers return to approved, never-approved ones to draft. */
    public function restore(Paper $paper, User $by): void
    {
        if ($paper->status !== Paper::STATUS_ARCHIVED) {
            throw new ExamRuleException('Only archived papers can be restored.');
        }
        $to = $paper->approved_at ? Paper::STATUS_APPROVED : Paper::STATUS_DRAFT;
        $paper->forceFill(['status' => $to])->save();
        $this->audit->log('paper.restored', $paper, ['status' => Paper::STATUS_ARCHIVED], ['status' => $to], null, $by->id);
    }

    public function delete(Paper $paper, User $by): void
    {
        if ($paper->status !== Paper::STATUS_DRAFT || $paper->exams()->withTrashed()->exists() || $paper->hasDeliveredAttempts()) {
            throw new ExamRuleException('Only draft papers that are not used by any examination can be deleted. Archive it instead.');
        }
        DB::transaction(function () use ($paper) {
            $paper->questions()->delete();
            $paper->sections()->delete();
            $paper->delete();
        });
        $this->audit->log('paper.deleted', $paper, $paper->only(['code', 'version', 'title']), [], null, $by->id);
    }

    // ------------------------------------------------------------------ copies & versions

    /** A new draft version of the same paper (same code, next version number). */
    public function newVersion(Paper $paper, User $by): Paper
    {
        $next = (int) Paper::withTrashed()->where('code', $paper->code)->max('version') + 1;

        return $this->copy($paper, $by, ['version' => $next, 'parent_id' => $paper->id], 'paper.new_version');
    }

    /** An independent copy under a new code. */
    public function duplicate(Paper $paper, User $by, string $code, string $title): Paper
    {
        return $this->copy($paper, $by, ['code' => $code, 'title' => $title, 'version' => 1, 'parent_id' => $paper->id], 'paper.duplicated');
    }

    private function copy(Paper $paper, User $by, array $overrides, string $event): Paper
    {
        return DB::transaction(function () use ($paper, $by, $overrides, $event) {
            $new = $paper->replicate(['status', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'review_comment', 'created_by', 'updated_by']);
            $new->fill($overrides)->forceFill(['status' => Paper::STATUS_DRAFT, 'created_by' => $by->id, 'updated_by' => $by->id])->save();
            $sectionMap = [];
            foreach ($paper->sections as $s) {
                $sectionMap[$s->id] = $new->sections()->create($s->only(['title', 'instructions', 'sort_order', 'total_marks', 'pick_count']))->id;
            }
            foreach ($paper->questions()->with('options')->get() as $q) {
                app(QuestionService::class)->cloneInto($q, $new, $sectionMap[$q->paper_section_id] ?? null, $q->sort_order, $by);
            }
            $this->audit->log($event, $new, [], ['source' => $paper->id, 'code' => $new->code, 'version' => $new->version], null, $by->id);

            return $new;
        });
    }
}
