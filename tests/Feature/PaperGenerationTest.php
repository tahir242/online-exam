<?php

namespace Tests\Feature;

use App\Jobs\GeneratePaperDraftJob;
use App\Models\AiPaperDraft;
use App\Models\AiProvider;
use App\Models\Paper;
use App\Models\Question;
use App\Models\User;
use App\Services\Ai\PaperDraftService;
use App\Services\Papers\PaperValidator;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/** Prompt and structure → generated questions → review → draft paper. */
class PaperGenerationTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    private AiProvider $provider;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Http::preventStrayRequests();
        $this->provider = AiProvider::factory()->create(['key' => 'local']);
        app(SettingsService::class)->setMany('ai', ['generation_enabled' => true, 'generation_provider' => 'local']);
        $this->author = $this->makeUser(User::ROLE_COORDINATOR);
        $this->actingAs($this->author);
    }

    private function form(array $changes = []): array
    {
        return array_replace([
            'title' => 'Biology mid-term', 'code' => 'bio-mid', 'duration_minutes' => 45, 'total_marks' => 12,
            'provider' => 'local', 'prompt' => 'First-year biology. Focus on cell structure; formal tone.',
            'sections' => [
                ['title' => 'Section A', 'instructions' => 'Choose one.', 'rows' => [['type' => 'mcq_single', 'count' => 2, 'marks' => 1, 'negative_marks' => 0.25, 'options' => 3]]],
                ['title' => 'Section B', 'rows' => [['type' => 'mcq_multiple', 'count' => 1, 'marks' => 2, 'options' => 4], ['type' => 'long', 'count' => 2, 'marks' => 4]]],
            ],
            'difficulty' => ['easy' => 40, 'medium' => 40, 'hard' => 20],
            'topics' => [['name' => 'Membranes', 'count' => 3]],
        ], $changes);
    }

    /** Answers every slot in the request. $alter can spoil a question; returning null leaves it out. */
    private function fakeModel(?callable $alter = null): void
    {
        $call = 0;
        Http::fake(['ai.test/api/chat' => function (Request $request) use ($alter, &$call) {
            $call++;
            $prompt = $request['messages'][1]['content'];
            preg_match_all('/- slot (\d+):.*?(?:, (\d+) options)?, (?:topic|any)/', $prompt, $slots, PREG_SET_ORDER);
            $multiple = str_contains($prompt, 'multiple answers');
            $questions = [];
            foreach ($slots as $m) {
                $n = (int) $m[1];
                $question = ['slot' => $n, 'body' => "Is a<b for case {$n}?", 'explanation' => 'Because.'];
                if (! empty($m[2])) {
                    $question['options'] = array_map(fn ($i) => ['text' => "Option text {$i}", 'correct' => $i === 1 || ($multiple && $i === 2)], range(1, (int) $m[2]));
                } else {
                    $question += ['expected_answer' => 'Points', 'model_answer' => 'Full answer <script>alert(1)</script>', 'marking_scheme' => "Point one: 2\nPoint two: 2", 'evaluation_criteria' => ''];
                }
                $question = $alter ? $alter($question, $call) : $question;
                if ($question) {
                    $questions[] = $question;
                }
            }

            return Http::response(['done_reason' => 'stop', 'message' => ['content' => json_encode(['questions' => $questions])], 'prompt_eval_count' => 10, 'eval_count' => 20]);
        }]);
    }

    public function test_prompt_and_structure_become_a_valid_draft_paper_after_review(): void
    {
        $this->fakeModel();
        $this->post(route('admin.papers.ai.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect();

        $draft = AiPaperDraft::sole();
        $this->assertSame(AiPaperDraft::STATUS_READY, $draft->status);
        $this->assertCount(5, $draft->questions);
        $this->assertSame(0, Paper::count(), 'Nothing is written to a paper before the review.');
        Http::assertSent(fn (Request $r) => str_contains($r['messages'][1]['content'], 'Focus on cell structure') && str_contains($r['messages'][1]['content'], 'topic: Membranes'));

        $this->get(route('admin.papers.ai.show', $draft))->assertOk()->assertSee('Is a&lt;b for case 1?', false)->assertDontSee('<script>alert(1)', false);
        $this->post(route('admin.papers.ai.apply', $draft), ['slots' => [1, 2, 3, 4, 5]])->assertSessionHas('success');

        $paper = Paper::sole();
        $this->assertSame(['BIO-MID', Paper::STATUS_DRAFT, $this->author->id], [$paper->code, $paper->status, $paper->created_by]);
        $this->assertSame(['Section A', 'Section B'], $paper->sections->pluck('title')->all());
        $this->assertSame(['mcq_single', 'mcq_single', 'mcq_multiple', 'long', 'long'], $paper->questions->pluck('type')->all());
        $this->assertSame([0.25, 0.25, 0.0, 0.0, 0.0], $paper->questions->map(fn ($q) => (float) $q->negative_marks)->all());
        $this->assertStringContainsString('a&lt;b', $paper->questions[0]->body);
        $this->assertSame([], app(PaperValidator::class)->errors($paper));
        $this->assertSame([AiPaperDraft::STATUS_APPLIED, $paper->id], [$draft->refresh()->status, $draft->paper_id]);

        $this->post(route('admin.papers.ai.apply', $draft), ['slots' => [1]])->assertSessionHas('error');
        $this->assertSame(5, Question::count());
    }

    public function test_only_selected_questions_are_added(): void
    {
        $this->fakeModel();
        $this->post(route('admin.papers.ai.store'), $this->form());
        $this->post(route('admin.papers.ai.apply', AiPaperDraft::sole()), ['slots' => [2]]);
        $this->assertSame(1, Question::count());
        $this->assertSame(['Section A'], Paper::sole()->sections->pluck('title')->all());
    }

    public function test_questions_can_be_added_to_an_existing_draft_paper(): void
    {
        $paper = $this->makePaper(['status' => Paper::STATUS_DRAFT]);
        $this->fakeModel();
        $this->get(route('admin.papers.ai.create', ['paper' => $paper->id]))->assertOk()->assertDontSee('name="code"', false);
        $this->post(route('admin.papers.ai.store'), ['paper_id' => $paper->id] + array_diff_key($this->form(), array_flip(['title', 'code', 'total_marks', 'duration_minutes'])))->assertSessionHasNoErrors();
        $this->post(route('admin.papers.ai.apply', AiPaperDraft::sole()), ['slots' => [1, 2, 3, 4, 5]])->assertRedirect(route('admin.papers.show', $paper));

        $this->assertSame(1, Paper::count());
        $this->assertSame(9, $paper->questions()->count());
        $this->assertSame(['Section A', 'Section B'], $paper->sections()->pluck('title')->all());
    }

    public function test_locked_papers_are_refused(): void
    {
        $paper = $this->makePaper();
        $this->post(route('admin.papers.ai.store'), ['paper_id' => $paper->id] + $this->form())->assertForbidden();

        $paper->forceFill(['status' => Paper::STATUS_DRAFT])->save();
        $this->fakeModel();
        $this->post(route('admin.papers.ai.store'), ['paper_id' => $paper->id] + $this->form());
        $paper->forceFill(['status' => Paper::STATUS_APPROVED])->save();
        $this->post(route('admin.papers.ai.apply', AiPaperDraft::sole()), ['slots' => [1]])->assertForbidden();
        $this->assertSame(4, $paper->questions()->count());
    }

    public function test_unusable_questions_are_asked_for_again(): void
    {
        // First answer: no correct option in slot 1, a repeated question in slot 2.
        $this->fakeModel(function (array $q, int $call) {
            if ($call === 1 && $q['slot'] === 1) {
                $q['options'] = array_map(fn ($o) => ['correct' => false] + $o, $q['options']);
            }
            if ($call === 1 && $q['slot'] === 2) {
                return ['slot' => 7] + $q;
            }

            return $q;
        });
        $this->post(route('admin.papers.ai.store'), $this->form());
        $draft = AiPaperDraft::sole();
        $this->assertSame(AiPaperDraft::STATUS_READY, $draft->status);
        $this->assertSame([1, 2, 3, 4, 5], array_column($draft->questions, 'slot'));
        Http::assertSentCount(4); // two calls for section A, one for each type of section B
        Http::assertSent(fn (Request $r) => str_contains($r['messages'][1]['content'], 'Your previous attempt was not usable') && str_contains($r['messages'][1]['content'], '- slot 1: '));
    }

    public function test_an_empty_reply_is_answered_with_what_is_missing(): void
    {
        $this->fakeModel(fn (array $q, int $call) => $call === 1 ? null : $q);
        $this->post(route('admin.papers.ai.store'), $this->form());

        $this->assertCount(5, AiPaperDraft::sole()->questions);
        $requests = Http::recorded()->map(fn ($pair) => $pair[0])->values();
        $list = $requests[0]['format']['properties']['questions'];
        $this->assertGreaterThan(0, $list['minItems']);
        $this->assertSame([3, 3], [$list['items']['properties']['options']['minItems'], $list['items']['properties']['options']['maxItems']]);
        $this->assertStringNotContainsString('no question was returned', $requests[0]['messages'][1]['content']);
        $this->assertStringContainsString('slot 1: no question was returned', $requests[1]['messages'][1]['content']);
    }

    public function test_question_text_that_gives_away_the_answer_is_refused(): void
    {
        $this->fakeModel(function (array $q, int $call) {
            if ($call === 1) {
                $q['body'] .= "\nSelect the correct option: correct: A";
            }

            return $q;
        });
        $this->post(route('admin.papers.ai.store'), $this->form());

        $this->assertCount(5, AiPaperDraft::sole()->questions);
        $this->assertStringNotContainsString('Select the correct', json_encode(AiPaperDraft::sole()->questions));
    }

    public function test_option_labels_and_repeated_options_are_removed(): void
    {
        $this->fakeModel(function (array $q) {
            if (isset($q['options'])) {
                $labelled = array_map(fn ($o, $i) => ['text' => chr(65 + $i).'. '.$o['text']] + $o, $q['options'], array_keys($q['options']));
                $q['body'] .= "\n".implode($q['slot'] === 1 ? "\n" : ' ', array_column($labelled, 'text'));
                $q['options'] = $labelled;
                $q['explanation'] = 'Option A is correct.';
            }

            return $q;
        });
        $this->post(route('admin.papers.ai.store'), $this->form());

        $questions = collect(AiPaperDraft::sole()->questions)->filter(fn ($q) => $q['options']);
        $this->assertNotEmpty($questions);
        foreach ($questions as $q) {
            $this->assertStringNotContainsString('Option text', $q['body']);
            $this->assertStringStartsWith('<p>Option text', $q['options'][0]['body']);
            $first = array_search('<p>Option text 1</p>', array_column($q['options'], 'body'), true);
            $this->assertStringContainsString('Option '.Question::LETTERS[$first].' is correct', $q['explanation']);
        }
    }

    public function test_missing_questions_are_reported_and_can_be_generated_later(): void
    {
        $broken = true;
        $this->fakeModel(function (array $q) use (&$broken) {
            return $broken && $q['slot'] === 2 ? null : $q;
        });
        $this->post(route('admin.papers.ai.store'), $this->form());
        $draft = AiPaperDraft::sole();
        $this->assertCount(4, $draft->questions);
        $this->get(route('admin.papers.ai.show', $draft))->assertSee('1 of 5 questions could not be generated');

        $broken = false;
        $this->post(route('admin.papers.ai.resume', $draft));
        $this->assertCount(5, $draft->refresh()->questions);
    }

    public function test_provider_failure_is_shown_and_can_be_retried(): void
    {
        Http::fake(['ai.test/*' => Http::response(['error' => 'model not found'], 404)]);
        $this->post(route('admin.papers.ai.store'), $this->form());
        $draft = AiPaperDraft::sole();
        $this->assertSame(AiPaperDraft::STATUS_FAILED, $draft->status);
        $this->get(route('admin.papers.ai.show', $draft))->assertOk()->assertSee('model not found')->assertSee('No questions generated')->assertSee('Try again');
    }

    public function test_a_job_delivered_twice_generates_once(): void
    {
        $this->fakeModel();
        $draft = AiPaperDraft::factory()->create(['ai_provider_id' => $this->provider->id, 'status' => AiPaperDraft::STATUS_PROCESSING]);
        (new GeneratePaperDraftJob($draft->id))->handle(app(PaperDraftService::class));
        Http::assertNothingSent();
    }

    public function test_discarded_draft_stays_discarded(): void
    {
        Queue::fake();
        $this->post(route('admin.papers.ai.store'), $this->form());
        $draft = AiPaperDraft::sole();
        $this->get(route('admin.papers.ai.show', $draft))->assertOk()->assertSee('of 5 questions');
        $this->getJson(route('admin.papers.ai.status', $draft))->assertExactJson(['running' => true, 'status' => 'queued', 'generated' => 0, 'total' => 5]);
        $this->delete(route('admin.papers.ai.destroy', $draft));
        app(PaperDraftService::class)->generate($draft->id);
        $this->assertSame(AiPaperDraft::STATUS_DISCARDED, $draft->refresh()->status);
    }

    public function test_structure_is_validated_before_anything_is_sent(): void
    {
        $cases = [
            'sections' => ['questions_per_candidate' => 2],
            'difficulty' => ['difficulty' => ['easy' => 50, 'medium' => 20, 'hard' => 20]],
            'topics' => ['topics' => [['name' => 'Cells', 'count' => 6]]],
            'prompt' => ['prompt' => ''],
            'provider' => ['provider' => 'openai'],
            'code' => ['code' => ''],
        ];
        foreach ($cases as $field => $change) {
            $this->post(route('admin.papers.ai.store'), $this->form($change))->assertSessionHasErrors($field);
        }
        $this->assertSame(0, AiPaperDraft::count());
    }

    private function fakePlan(array $plan): void
    {
        Http::fake(['ai.test/api/chat' => Http::response(['done_reason' => 'stop', 'message' => ['content' => json_encode($plan + [
            'title' => '', 'duration_minutes' => 0, 'total_marks' => 0, 'sections' => [], 'difficulty' => ['easy' => 0, 'medium' => 0, 'hard' => 0], 'topics' => [],
        ])]])]);
    }

    private function planRow(string $type, int $count, float $marks): array
    {
        return ['type' => $type, 'count' => $count, 'marks_each' => $marks, 'negative_marks' => 0, 'options' => 0];
    }

    public function test_instructions_fill_in_the_setup(): void
    {
        $this->makePaper(['code' => 'CELL-BIOLOGY']);
        $this->fakePlan(['title' => 'Cell Biology', 'duration_minutes' => 45, 'total_marks' => 0,
            'sections' => [['title' => '', 'instructions' => '', 'answer_count' => 0, 'questions' => [$this->planRow('mcq_single', 10, 1), $this->planRow('long', 2, 0)]]],
            'difficulty' => ['easy' => 20, 'medium' => 60, 'hard' => 20],
            'topics' => [['name' => 'genes', 'count' => 4], ['name' => 'Invented', 'count' => 10], ['name' => 'membranes', 'count' => 99]]]);
        $url = $this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local',
            'prompt' => 'Cell Biology, 45 minutes. Ten MCQs of 1 mark, two long ones. 4 on genes, also membranes. 20% easy, 60% medium, 20% hard.'])->assertStatus(202)->json('url');

        $plan = $this->getJson($url)->assertOk()->assertJsonPath('status', 'ready')->json('plan');
        $this->assertSame(['Cell Biology', 'CELL-BIOLOGY-2', 45], [$plan['title'], $plan['code'], $plan['duration_minutes']]);
        $this->assertSame('Section A', $plan['sections'][0]['title']);
        $this->assertEquals([[10, 1], [2, 5]], array_map(fn ($r) => [$r['count'], $r['marks']], $plan['sections'][0]['rows']));
        $this->assertSame(['easy' => 20, 'medium' => 60, 'hard' => 20], $plan['difficulty']);
        $this->assertSame([['name' => 'genes', 'count' => 4]], $plan['topics'], 'Topics and numbers that are not in the instructions are dropped.');
        $this->assertSame(['Suggested, because your instructions do not say: Long question (5 marks each).'], $plan['notes']);

        $this->actingAs($this->makeUser(User::ROLE_COORDINATOR))->getJson($url)->assertNotFound();
    }

    public function test_one_missing_mark_is_worked_out_from_the_total(): void
    {
        $this->fakePlan(['total_marks' => 30, 'sections' => [['title' => '', 'instructions' => '', 'answer_count' => 0,
            'questions' => [$this->planRow('mcq_single', 10, 1), $this->planRow('long', 2, 0)]]]]);
        $plan = $this->getJson($this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local', 'prompt' => '30 marks: 10 MCQs of 1 mark and 2 long questions.'])->json('url'))->json('plan');
        $this->assertEquals(10, $plan['sections'][0]['rows'][1]['marks']);
        $this->assertSame('Long question: 10 marks each was worked out from your total marks.', $plan['notes'][0]);
    }

    public function test_plain_statements_are_read_even_when_the_model_overlooks_them(): void
    {
        $this->fakePlan([]);
        foreach (['Time 1 hour 30 minutes, total marks: 40. 20% easy, medium 50%, 30% hard' => [90, 40], '45-minute quiz, 25 marks in total, easy: 20%, 50% medium, 30% hard' => [45, 25],
            '2 hours. Total 10 questions. 20% easy, 50% medium, 30% hard' => [120, null]] as $prompt => [$minutes, $total]) {
            $plan = $this->getJson($this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local', 'prompt' => $prompt])->json('url'))->json('plan');
            $this->assertEquals([$minutes, $total, ['easy' => 20, 'medium' => 50, 'hard' => 30]], [$plan['duration_minutes'], $plan['total_marks'], $plan['difficulty']], $prompt);
        }
    }

    public function test_written_questions_are_read_exactly_whatever_the_model_says(): void
    {
        $section = fn (string $title, array $rows) => ['title' => $title, 'answer_count' => 0, 'questions' => $rows];
        $this->fakePlan(['sections' => [$section('Difficulty', [$this->planRow('mcq_single', 2, 1), $this->planRow('long', 3, 4)]), $section('Kidney', [$this->planRow('long', 2, 4)])],
            'topics' => [['name' => 'kidney', 'count' => 2]]]);
        $cases = [
            'Physiology, 45 minutes. 2 MCQs of 1 mark and one long question of 4 marks. 1 question about the heart and 2 about the kidney. No trick questions.' => [['mcq_single', 2, 1, 0], ['long', 1, 4, 0]],
            "Questions:\n- 10 multiple-choice questions, 1 mark each, negative marking 0.25\n- 3 short questions, 2 marks each\n- 1 long question, 4 marks" => [['mcq_single', 10, 1, 0.25], ['short', 3, 2, 0], ['long', 1, 4, 0]],
            'Total 26 marks: 10 MCQs of 1 mark with 0.25 negative marking, 3 short questions and 2 long questions of 5 marks each.' => [['mcq_single', 10, 1, 0.25], ['short', 3, 2, 0], ['long', 2, 5, 0]],
            'Twenty single best answer MCQs worth 0.5 marks and 5 MCQs with multiple answers, 2 marks each' => [['mcq_single', 20, 0.5, 0], ['mcq_multiple', 5, 2, 0]],
        ];
        foreach ($cases as $prompt => $expected) {
            $plan = $this->getJson($this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local', 'prompt' => $prompt])->json('url'))->json('plan');
            $this->assertSame(['Section A'], array_column($plan['sections'], 'title'), $prompt);
            $this->assertEquals($expected, array_map(fn ($r) => [$r['type'], $r['count'], $r['marks'], $r['negative_marks']], $plan['sections'][0]['rows']), $prompt);
        }
    }

    public function test_topic_counts_written_in_sentences_are_read(): void
    {
        $this->fakePlan([]);
        $cases = [
            '2 MCQs and one long question. 1 question should be about the heart and 2 about the kidney. Simple English.' => ['heart' => 1, 'kidney' => 2],
            '15 MCQs: eight questions on cell division, 5 from chapter 2, no trick questions.' => ['cell division' => 8, 'chapter 2' => 5],
            '20 questions on physiology, 5 on the heart and 6 on lungs.' => ['heart' => 5, 'lungs' => 6],
            'Ten MCQs of 1 mark about general topics' => [],
        ];
        foreach ($cases as $prompt => $expected) {
            $plan = $this->getJson($this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local', 'prompt' => $prompt])->json('url'))->json('plan');
            $this->assertSame($expected, array_column($plan['topics'], 'count', 'name'), $prompt);
        }
    }

    public function test_named_sections_come_from_the_model_and_are_compared_with_the_text(): void
    {
        $section = fn (string $title, array $rows) => ['title' => $title, 'answer_count' => 0, 'questions' => $rows];
        $this->fakePlan(['sections' => [$section('Section A', [$this->planRow('mcq_single', 5, 1)]), $section('Section B', [$this->planRow('long', 3, 4)]), $section('Kidney', [$this->planRow('long', 2, 4)])],
            'topics' => [['name' => 'kidney', 'count' => 2]]]);
        $plan = $this->getJson($this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local',
            'prompt' => 'Section A: 5 MCQs of 1 mark. Section B: 2 long questions of 4 marks. 2 about the kidney.'])->json('url'))->json('plan');
        $this->assertSame(['Section A', 'Section B'], array_column($plan['sections'], 'title'));
        $this->assertSame('Your instructions seem to ask for 2 long question(s), but the setup has 3.', $plan['notes'][0]);
    }

    public function test_missing_numbers_are_pointed_out(): void
    {
        $this->fakePlan([]);
        $plan = $this->getJson($this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local', 'prompt' => "Cells.\nQuestions per topic:\n- Genes: 2"])->json('url'))->json('plan');
        $this->assertStringContainsString('do not say how many questions', $plan['notes'][0]);
        $this->assertNull($plan['difficulty']);
        $this->assertStringContainsString('the time, the difficulty', implode(' ', $plan['notes']));
        $this->assertSame([['name' => 'Genes', 'count' => 2]], $plan['topics']);
    }

    public function test_reading_failure_is_reported(): void
    {
        Http::fake(['ai.test/*' => Http::response(['error' => 'model not found'], 404)]);
        $url = $this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local', 'prompt' => 'Ten questions on cells.'])->json('url');
        $this->assertStringContainsString('model not found', $this->getJson($url)->assertJsonPath('status', 'failed')->json('error'));
        $this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local', 'prompt' => ''])->assertUnprocessable();
    }

    public function test_total_marks_follow_from_the_sections(): void
    {
        Queue::fake();
        $this->post(route('admin.papers.ai.store'), $this->form(['total_marks' => 99]))->assertSessionHasNoErrors();
        $this->assertEquals(12, AiPaperDraft::sole()->parameters['paper']['total_marks']);
    }

    public function test_code_taken_meanwhile_is_reported(): void
    {
        $this->fakeModel();
        $this->post(route('admin.papers.ai.store'), $this->form());
        $this->makePaper(['code' => 'BIO-MID']);
        $this->post(route('admin.papers.ai.apply', AiPaperDraft::sole()), ['slots' => [1]])->assertSessionHas('error');
        $this->assertSame(1, Paper::count());
    }

    public function test_access_is_limited_to_authors_and_their_own_drafts(): void
    {
        $draft = AiPaperDraft::factory()->create(['user_id' => $this->author->id]);
        $this->actingAs($this->makeUser(User::ROLE_COORDINATOR));
        $this->get(route('admin.papers.ai.show', $draft))->assertNotFound();
        $this->post(route('admin.papers.ai.apply', $draft), ['slots' => [1]])->assertNotFound();

        $this->actingAs($this->makeUser(User::ROLE_EXAMINER));
        $this->get(route('admin.papers.ai.create'))->assertForbidden();
        $this->postJson(route('admin.papers.ai.plan'), ['provider' => 'local', 'prompt' => 'Ten questions on cells.'])->assertForbidden();
        $this->post(route('admin.papers.ai.store'), $this->form())->assertForbidden();
    }

    public function test_feature_switch_hides_and_blocks_generation(): void
    {
        $this->get(route('admin.papers.index'))->assertSee('Generate with AI');
        $this->get(route('admin.papers.ai.create'))->assertOk()->assertSee('1. Describe the paper')->assertSee('Help and template');
        app(SettingsService::class)->setMany('ai', ['generation_enabled' => false]);
        $this->get(route('admin.papers.index'))->assertDontSee('Generate with AI');
        $this->get(route('admin.papers.ai.create'))->assertRedirect(route('admin.papers.index'));
        $this->post(route('admin.papers.ai.store'), $this->form())->assertSessionHas('error');
        $this->assertSame(0, AiPaperDraft::count());
    }
}
