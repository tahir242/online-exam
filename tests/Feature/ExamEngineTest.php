<?php

namespace Tests\Feature;

use App\Models\AttemptQuestion;
use App\Models\ExamAttempt;
use App\Models\User;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\ExamRuleException;
use App\Services\Exam\ResultService;
use App\Services\Papers\PaperValidator;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

class ExamEngineTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function startAttempt(User $student, $exam): ExamAttempt
    {
        $this->actingAs($student)->post(route('student.exam.start', $exam), ['confirm_identity' => 1, 'agree' => 1])
            ->assertRedirect();

        return ExamAttempt::where('user_id', $student->id)->where('exam_id', $exam->id)->firstOrFail();
    }

    /** @return array<int, AttemptQuestion> keyed by sort position (0-based, unshuffled paper) */
    private function items(ExamAttempt $attempt): array
    {
        return $attempt->attemptQuestions()->with('question.options')->orderBy('position')->get()->values()->all();
    }

    private function option(AttemptQuestion $aq, int $index): int
    {
        return $aq->question->options->sortBy('sort_order')->values()[$index]->id;
    }

    public function test_start_requires_confirmation_and_registration(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);

        // Not registered → no attempt.
        $this->actingAs($student)->post(route('student.exam.start', $exam), ['confirm_identity' => 1, 'agree' => 1]);
        $this->assertDatabaseCount('exam_attempts', 0);

        $this->register($student, $exam);
        $this->actingAs($student)->post(route('student.exam.start', $exam), [])->assertSessionHasErrors(['confirm_identity', 'agree']);
        $this->assertDatabaseCount('exam_attempts', 0);

        $attempt = $this->startAttempt($student, $exam);
        $this->assertSame('in_progress', $attempt->status);
        $this->assertTrue($attempt->deadline_at->equalTo($exam->ends_at), 'Fixed window: deadline is the window end.');
        $this->assertSame(4, $attempt->attemptQuestions()->count());

        // Starting again resumes the same attempt.
        $this->startAttempt($student, $exam);
        $this->assertDatabaseCount('exam_attempts', 1);
    }

    public function test_exam_cannot_start_outside_window(): void
    {
        $student = $this->makeUser(User::ROLE_STUDENT);
        $future = $this->makeExam(['starts_at' => now()->addHour()]);
        $past = $this->makeExam(['starts_at' => now()->subHours(3)]);
        $this->register($student, $future);
        $this->register($student, $past);

        foreach ([$future, $past] as $exam) {
            $this->actingAs($student)->post(route('student.exam.start', $exam), ['confirm_identity' => 1, 'agree' => 1]);
        }
        $this->assertDatabaseCount('exam_attempts', 0);
    }

    public function test_page_never_contains_answer_keys(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);

        $html = $this->actingAs($student)->get(route('attempt.take', $attempt))->assertOk()->getContent();
        $this->assertStringNotContainsString('is_correct', $html);
        $this->assertStringNotContainsString('Model answer', $html);
        $this->assertStringNotContainsString('answer_key', $html);

        $state = $this->actingAs($student)->getJson(route('attempt.state', $attempt))->assertOk()->getContent();
        $this->assertStringNotContainsString('is_correct', $state);
    }

    public function test_other_students_and_staff_cannot_use_an_attempt(): void
    {
        $exam = $this->makeExam();
        $owner = $this->makeUser(User::ROLE_STUDENT);
        $other = $this->makeUser(User::ROLE_STUDENT);
        $this->register($owner, $exam);
        $attempt = $this->startAttempt($owner, $exam);
        $aq = $this->items($attempt)[0];

        $this->actingAs($other)->get(route('attempt.take', $attempt))->assertForbidden();
        $this->actingAs($other)->postJson(route('attempt.save', $attempt), ['id' => $aq->id, 'rev' => 1, 'selected' => [$this->option($aq, 1)]])->assertForbidden();
        $this->actingAs($this->makeUser(User::ROLE_ADMIN))->get(route('attempt.take', $attempt))->assertForbidden();
    }

    public function test_written_answers_are_saved_as_sanitised_rich_text(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        $long = $this->items($attempt)[3];
        $save = fn (array $data) => $this->actingAs($student)->postJson(route('attempt.save', $attempt), $data)->assertOk();

        $save(['id' => $long->id, 'rev' => 1, 'text' => '<p>The <strong>vagus</strong> nerve<script>alert(1)</script><img src="https://evil.test/x.png" onerror="x()"></p><ul><li>point</li></ul>', 'review' => true]);
        $stored = $long->fresh()->answer_text;
        $this->assertStringContainsString('<strong>vagus</strong>', $stored);
        $this->assertStringContainsString('<li>point</li>', $stored);
        $this->assertStringNotContainsString('script', $stored);
        $this->assertStringNotContainsString('evil.test', $stored);
        $this->assertTrue((bool) $long->fresh()->is_marked_for_review);

        // An editor that is empty except for markup counts as no answer.
        $save(['id' => $long->id, 'rev' => 2, 'text' => '<p></p>']);
        $this->assertNull($long->fresh()->answer_text);
    }

    /**
     * A save request loads its attempt when it starts; a submission can complete before the save
     * writes. The save must then be refused, not land on a submitted (and possibly scored) attempt.
     */
    public function test_a_save_that_races_a_submission_is_refused(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        [$single] = $this->items($attempt);
        $delivery = app(ExamDeliveryService::class);
        $delivery->saveAnswer($attempt, $single->id, ['rev' => 1, 'selected' => [$this->option($single, 0)], 'review' => false]);

        $asLoadedBySaveRequest = ExamAttempt::findOrFail($attempt->id);
        $this->assertTrue($delivery->submit(ExamAttempt::findOrFail($attempt->id), 'student'));
        $scored = $attempt->fresh()->answered_count;

        try {
            $delivery->saveAnswer($asLoadedBySaveRequest, $single->id, ['rev' => 2, 'selected' => [$this->option($single, 1)], 'review' => false]);
            $this->fail('A save after submission must be refused.');
        } catch (ExamRuleException $e) {
            $this->assertSame(409, $e->status);
        }
        $single->refresh();
        $this->assertSame([$this->option($single, 0)], $single->selected_option_ids);
        $this->assertSame(1, (int) $single->revision);
        $this->assertSame($scored, $attempt->fresh()->answered_count);
    }

    public function test_a_save_follows_the_current_deadline_not_the_one_loaded_with_the_request(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        [$single] = $this->items($attempt);
        $asLoaded = ExamAttempt::findOrFail($attempt->id);

        // An invigilator ends the time window early (deadline moved into the past) after the request loaded the attempt.
        $attempt->forceFill(['deadline_at' => now()->subMinute()])->save();
        $this->expectException(ExamRuleException::class);
        app(ExamDeliveryService::class)->saveAnswer($asLoaded, $single->id, ['rev' => 1, 'selected' => [$this->option($single, 0)]]);
    }

    /** A submitted attempt with one written answer awaiting marks. */
    private function submittedWithEssay($exam): AttemptQuestion
    {
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        $long = collect($this->items($attempt))->first(fn ($aq) => $aq->question->type === 'long');
        $this->actingAs($student)->postJson(route('attempt.save', $attempt), ['id' => $long->id, 'rev' => 1, 'text' => '<p>Essay</p>', 'review' => false])->assertOk();
        $this->actingAs($student)->postJson(route('attempt.submit', $attempt))->assertOk();

        return $long->fresh();
    }

    public function test_examiners_mark_only_examinations_they_are_assigned_to(): void
    {
        $mine = $this->makeExam(['title' => 'Assigned sitting']);
        $other = $this->makeExam(['title' => 'Someone else sitting']);
        $examiner = $this->makeUser(User::ROLE_EXAMINER);
        $mine->staff()->attach($examiner->id, ['role' => 'examiner']);
        $myEssay = $this->submittedWithEssay($mine);
        $otherEssay = $this->submittedWithEssay($other);

        $this->actingAs($examiner)->get(route('evaluation.index'))->assertOk()
            ->assertSee('Assigned sitting')->assertDontSee('Someone else sitting');
        $this->actingAs($examiner)->get(route('evaluation.exam', $other))->assertForbidden();
        $this->actingAs($examiner)->get(route('evaluation.attempt', $otherEssay->exam_attempt_id))->assertForbidden();
        $this->actingAs($examiner)->put(route('evaluation.mark', $otherEssay), ['marks' => 4])->assertForbidden();
        $this->assertNull($otherEssay->fresh()->awarded_marks);
        // Nor through the staff results pages.
        $this->actingAs($examiner)->get(route('results.index'))->assertForbidden();
        $this->actingAs($examiner)->get(route('results.attempt', $otherEssay->exam_attempt_id))->assertForbidden();

        // Their own examination works as before.
        $this->actingAs($examiner)->get(route('evaluation.exam', $mine))->assertOk();
        $this->actingAs($examiner)->get(route('evaluation.attempt', $myEssay->exam_attempt_id))->assertOk();
        $this->actingAs($examiner)->put(route('evaluation.mark', $myEssay), ['marks' => 4])->assertSessionHasNoErrors();
        $this->assertEquals(4, (float) $myEssay->fresh()->awarded_marks);

        // Moderators (administrators by default) mark across all examinations.
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $this->actingAs($admin)->get(route('evaluation.index'))->assertOk()->assertSee('Assigned sitting')->assertSee('Someone else sitting');
        $this->actingAs($admin)->put(route('evaluation.mark', $otherEssay), ['marks' => 2])->assertSessionHasNoErrors();
    }

    public function test_the_pass_mark_cannot_exceed_the_paper_total(): void
    {
        $paper = $this->makePaper(); // 7 marks
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $form = fn (array $over) => array_merge([
            'title' => 'Pass mark exam', 'code' => 'PM-'.uniqid(), 'paper_id' => $paper->id,
            'mode' => 'online', 'starts_at' => now()->addDay()->format('Y-m-d H:i'), 'duration_minutes' => 60, 'timing_mode' => 'fixed_window',
            'max_attempts' => 1, 'negative_marking' => 0, 'floor_score_at_zero' => 0, 'registration_requires_approval' => 0,
            'result_policy' => 'manual', 'allow_answer_review' => 0, 'require_fullscreen' => 0,
            'violation_warning_threshold' => 1, 'max_violations' => 0, 'violation_action' => 'record', 'status' => 'draft',
        ], $over);

        $this->actingAs($admin)->post(route('admin.exams.store'), $form(['passing_marks' => 8]))
            ->assertSessionHasErrors(['passing_marks' => "The pass mark cannot be more than the paper's total of 7 marks."]);
        $this->assertDatabaseMissing('exams', ['title' => 'Pass mark exam']);
        $this->actingAs($admin)->post(route('admin.exams.store'), $form(['passing_marks' => 7]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.exams.store'), $form(['passing_marks' => null]))->assertSessionHasNoErrors();

        // An exam saved with a pass mark the paper cannot reach blocks the paper's validation.
        $this->makeExam(['passing_marks' => 9], $paper);
        $this->assertContains('Examination "Test exam" has a pass mark of 9, more than the 7 marks this paper gives, so every candidate would fail.',
            app(PaperValidator::class)->errors($paper));
    }

    public function test_results_cannot_be_acted_on_while_the_candidate_is_writing(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        $admin = $this->makeUser(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('results.action', $attempt), ['action' => 'withhold'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'still writing'));
        $this->assertSame('pending', $attempt->fresh()->result_status);

        // After submission the result follows the normal path and can then be withheld.
        $this->actingAs($student)->postJson(route('attempt.submit', $attempt))->assertOk();
        $this->assertSame('under_review', $attempt->fresh()->result_status, 'Nothing answered, so nothing to mark.');
        $this->actingAs($admin)->post(route('results.action', $attempt), ['action' => 'withhold'])->assertSessionHas('success');
        $this->assertSame('withheld', $attempt->fresh()->result_status);
    }

    public function test_rescheduling_a_running_examination_never_cuts_candidates_short(): void
    {
        // A whole minute, as the form submits times to the minute.
        $exam = $this->makeExam(['starts_at' => now()->subMinutes(10)->startOfMinute(), 'duration_minutes' => 60]);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        $deadline = $attempt->fresh()->deadline_at;
        // This candidate was given 5 extra minutes from live monitoring.
        $attempt->forceFill(['deadline_at' => $deadline->copy()->addMinutes(5)])->save();

        $admin = $this->makeUser(User::ROLE_ADMIN);
        $local = fn ($t) => $t->copy()->setTimezone(Format::tz())->format('Y-m-d H:i');
        $form = fn (array $over) => array_merge([
            'title' => $exam->title, 'code' => $exam->code, 'paper_id' => $exam->paper_id, 'course_id' => $exam->course_id,
            'mode' => 'online', 'starts_at' => $local($exam->starts_at), 'duration_minutes' => 60, 'timing_mode' => 'fixed_window',
            'max_attempts' => 1, 'negative_marking' => 1, 'floor_score_at_zero' => 0, 'registration_requires_approval' => 0,
            'result_policy' => 'manual', 'allow_answer_review' => 1, 'require_fullscreen' => 0,
            'violation_warning_threshold' => 1, 'max_violations' => 0, 'violation_action' => 'record', 'status' => 'scheduled',
        ], $over);

        // Moving the start earlier (so the window would close before the candidate's time is up) is refused.
        $this->actingAs($admin)->put(route('admin.exams.update', $exam), $form(['starts_at' => $local($exam->starts_at->copy()->subMinutes(70))]))
            ->assertSessionHasErrors('starts_at');
        $this->assertStringContainsString('1 candidate(s) are writing', session('errors')->first('starts_at'));
        $this->assertTrue($attempt->fresh()->isInProgress());
        $this->assertEquals($deadline->copy()->addMinutes(5), $attempt->fresh()->deadline_at);

        // Extending the window by 15 minutes adds 15 minutes for the candidate, on top of their extension.
        $this->actingAs($admin)->put(route('admin.exams.update', $exam), $form(['duration_minutes' => 75]))->assertSessionHasNoErrors();
        $this->assertEquals($deadline->copy()->addMinutes(20), $attempt->fresh()->deadline_at);
        $this->assertTrue($attempt->fresh()->isInProgress());
    }

    public function test_instant_results_marked_by_hand_go_to_review_instead_of_publishing(): void
    {
        // Objective-only paper (so "instant" is allowed), but Q3 has no answer key: it needs an examiner.
        $paper = $this->makePaper();
        $paper->questions()->where('type', 'long')->each(fn ($q) => $q->delete());
        $keyless = $paper->questions()->where('body', '<p>Another single?</p>')->first();
        $keyless->options()->update(['is_correct' => false]);
        $exam = $this->makeExam(['result_policy' => 'instant'], $paper);

        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        $aq = collect($this->items($attempt))->first(fn ($i) => $i->question_id === $keyless->id);
        $this->actingAs($student)->postJson(route('attempt.save', $attempt), ['id' => $aq->id, 'rev' => 1, 'selected' => [$keyless->options()->first()->id], 'review' => false])->assertOk();
        $this->actingAs($student)->postJson(route('attempt.submit', $attempt))->assertOk();
        $this->assertSame('evaluating', $attempt->fresh()->result_status);

        $admin = $this->makeUser(User::ROLE_ADMIN);
        $this->actingAs($admin)->put(route('evaluation.mark', $aq), ['marks' => 1])->assertSessionHasNoErrors();
        $attempt->refresh();
        $this->assertSame('under_review', $attempt->result_status, 'Hand-marked results are reviewed, not published instantly.');
        $this->assertNull($attempt->published_at);
        $this->actingAs($student)->get(route('student.results.show', $attempt))->assertForbidden();

        // An instant exam the system scores on its own still publishes straight away.
        $auto = $this->makeExam(['result_policy' => 'instant'], tap($this->makePaper(), fn ($p) => $p->questions()->where('type', 'long')->each(fn ($q) => $q->delete())));
        $other = $this->makeUser(User::ROLE_STUDENT);
        $this->register($other, $auto);
        $second = $this->startAttempt($other, $auto);
        $this->actingAs($other)->postJson(route('attempt.submit', $second))->assertOk();
        $this->assertSame('published', $second->fresh()->result_status);
    }

    public function test_results_with_unmarked_answers_cannot_be_verified_or_approved(): void
    {
        $exam = $this->makeExam();
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $essay = $this->submittedWithEssay($exam);
        $attempt = $essay->attempt;
        $act = fn (string $action) => $this->actingAs($admin)->post(route('results.action', $attempt), ['action' => $action]);

        // Withhold during marking, then re-open: "under review" with the essay still unmarked.
        $act('withhold');
        $act('reopen');
        $attempt->refresh();
        $this->assertSame('under_review', $attempt->result_status);
        $this->assertSame(1, $attempt->pending_evaluation_count);

        $act('verify')->assertSessionHas('error', fn ($m) => str_contains($m, '1 answer(s) still need marks'));
        $act('approve')->assertSessionHas('error', fn ($m) => str_contains($m, 'still need marks'));
        $this->actingAs($admin)->post(route('results.bulk', $exam), ['action' => 'approve', 'scope' => 'eligible'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, '0 result(s) updated') && str_contains($m, 'still need marks'));
        $attempt->refresh();
        $this->assertSame('under_review', $attempt->result_status);
        $this->assertNull($attempt->approved_at);

        // Once marked, the essay can be approved (and was never locked against marking).
        $this->actingAs($admin)->put(route('evaluation.mark', $essay), ['marks' => 3])->assertSessionHasNoErrors();
        $act('approve')->assertSessionHas('success');
        $this->assertSame('approved', $attempt->fresh()->result_status);
    }

    public function test_withholding_is_not_a_way_around_approval(): void
    {
        $exam = $this->makeExam(['result_policy' => 'after_verification']);
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $essay = $this->submittedWithEssay($exam);
        $attempt = $essay->attempt;
        $this->actingAs($admin)->put(route('evaluation.mark', $essay), ['marks' => 2])->assertSessionHasNoErrors();
        $this->assertSame('under_review', $attempt->fresh()->result_status);
        $act = fn (string $action) => $this->actingAs($admin)->post(route('results.action', $attempt), ['action' => $action]);

        // Never approved: withhold, then publish is refused.
        $act('withhold')->assertSessionHas('success');
        $act('publish')->assertSessionHas('error', fn ($m) => str_contains($m, 'approved before publication'));
        $this->assertSame('withheld', $attempt->fresh()->result_status);

        // Approved, then withheld: publishing again is fine (that approval still stands)…
        $act('reopen');
        $act('approve')->assertSessionHas('success');
        $act('withhold');
        // …but the marks it approved cannot change, and recalculation leaves it alone.
        $this->actingAs($admin)->put(route('evaluation.mark', $essay), ['marks' => 4])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Re-open it'));
        $this->actingAs($admin)->post(route('results.recalculate', $exam))->assertSessionHas('success', fn ($m) => str_starts_with($m, '0 result(s)'));
        $this->assertEquals(2, (float) $essay->fresh()->awarded_marks);
        $act('publish')->assertSessionHas('success');
        $this->assertSame('published', $attempt->fresh()->result_status);

        // Re-opening clears the approval: changed marks need a new one.
        $act('withhold');
        $act('reopen');
        $attempt->refresh();
        $this->assertNull($attempt->approved_at);
        $this->assertNull($attempt->verified_at);
        $this->actingAs($admin)->put(route('evaluation.mark', $essay), ['marks' => 4])->assertSessionHasNoErrors();
        $act('withhold');
        $act('publish')->assertSessionHas('error');
        $this->assertSame('withheld', $attempt->fresh()->result_status);
    }

    public function test_answers_cannot_be_marked_while_the_candidate_is_still_writing(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        $long = collect($this->items($attempt))->first(fn ($aq) => $aq->question->type === 'long');
        $save = fn (array $data) => $this->actingAs($student)->postJson(route('attempt.save', $attempt), $data);
        $save(['id' => $long->id, 'rev' => 1, 'text' => '<p>First draft</p>', 'review' => false])->assertOk();

        // A crafted request straight to the marking endpoint (the marking page itself already refuses).
        $examiner = $this->makeUser(User::ROLE_EXAMINER);
        $exam->staff()->attach($examiner->id, ['role' => 'examiner']);
        $this->actingAs($examiner)->put(route('evaluation.mark', $long), ['marks' => 4, 'comment' => 'Early'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'still writing'));
        $long->refresh();
        $this->assertNull($long->awarded_marks);
        $this->assertNull($long->evaluated_by);
        $this->assertSame(0, $long->evaluations()->count());

        // The candidate changes the answer and submits; the answer is then marked as finally given.
        $save(['id' => $long->id, 'rev' => 2, 'text' => '<p>Final answer</p>', 'review' => false])->assertOk();
        $this->actingAs($student)->postJson(route('attempt.submit', $attempt))->assertOk();
        $this->assertSame(1, $attempt->fresh()->pending_evaluation_count, 'The written answer still needs marks after submission.');
        $this->actingAs($examiner)->put(route('evaluation.mark', $long), ['marks' => 3])->assertSessionHasNoErrors();
        $this->assertEquals(3, (float) $long->fresh()->awarded_marks);
        $this->assertSame(0, $attempt->fresh()->pending_evaluation_count);
    }

    public function test_browser_activity_after_submission_is_not_counted_as_a_violation(): void
    {
        $exam = $this->makeExam(['max_violations' => 1, 'violation_action' => 'flag']);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        $delivery = app(ExamDeliveryService::class);

        $asLoadedByEventRequest = ExamAttempt::findOrFail($attempt->id);
        $delivery->submit(ExamAttempt::findOrFail($attempt->id), 'student');
        $result = $delivery->recordActivity($asLoadedByEventRequest, 'tab_hidden');

        $this->assertNull($result['action']);
        $attempt->refresh();
        $this->assertSame(0, (int) $attempt->violation_count);
        $this->assertFalse((bool) $attempt->flagged);
    }

    public function test_save_conflicts_from_another_window_report_the_stored_answer(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        [$single] = $this->items($attempt);
        $save = fn (array $data) => $this->actingAs($student)->postJson(route('attempt.save', $attempt), $data);
        [$a, $b] = [$this->option($single, 0), $this->option($single, 1)];

        // Tab A and tab B both start at revision 0; A saves first.
        $save(['id' => $single->id, 'rev' => 1, 'selected' => [$a], 'review' => false])->assertOk()->assertJson(['saved' => true, 'rev' => 1]);

        // B's save with the same revision but a different answer is refused, and is told what is stored.
        $save(['id' => $single->id, 'rev' => 1, 'selected' => [$b], 'review' => true])->assertOk()
            ->assertJson(['saved' => false, 'reason' => 'stale', 'rev' => 1, 'answer' => ['selected' => [$a], 'review' => false]]);
        $this->assertSame([$a], $single->fresh()->selected_option_ids);

        // B re-sends its answer above the stored revision (latest action wins).
        $save(['id' => $single->id, 'rev' => 2, 'selected' => [$b], 'review' => true])->assertOk()->assertJson(['saved' => true, 'rev' => 2]);
        $this->assertSame([$b], $single->fresh()->selected_option_ids);

        // A retry of a save that already landed (lost response) is reported as saved, not as a conflict.
        $save(['id' => $single->id, 'rev' => 2, 'selected' => [$b], 'review' => true])->assertOk()->assertJson(['saved' => true, 'rev' => 2]);
        $save(['id' => $single->id, 'rev' => 2, 'review' => true])->assertOk()->assertJson(['saved' => true]);
        // Same revision, different review flag: still a conflict.
        $save(['id' => $single->id, 'rev' => 2, 'review' => false])->assertOk()->assertJson(['saved' => false, 'answer' => ['review' => true]]);
    }

    public function test_autosave_validates_options_and_ignores_stale_revisions(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        [$single, $multiple] = $this->items($attempt);
        $save = fn (array $data) => $this->actingAs($student)->postJson(route('attempt.save', $attempt), $data);

        $save(['id' => $single->id, 'rev' => 2, 'selected' => [$this->option($single, 1)]])->assertOk()->assertJson(['saved' => true]);
        // An older request arriving late must not overwrite the newer answer.
        $save(['id' => $single->id, 'rev' => 1, 'selected' => [$this->option($single, 0)]])->assertOk()->assertJson(['saved' => false]);
        $this->assertSame([$this->option($single, 1)], $single->fresh()->selected_option_ids);

        // Options of another question, or two options on a single-choice question, are rejected.
        $save(['id' => $single->id, 'rev' => 3, 'selected' => [$this->option($multiple, 0)]])->assertStatus(422);
        $save(['id' => $single->id, 'rev' => 4, 'selected' => [$this->option($single, 0), $this->option($single, 1)]])->assertStatus(422);
        $save(['id' => 999999, 'rev' => 1, 'selected' => []])->assertStatus(404);

        $save(['id' => $multiple->id, 'rev' => 1, 'selected' => [$this->option($multiple, 2), $this->option($multiple, 0)], 'review' => true])->assertOk();
        $fresh = $multiple->fresh();
        $this->assertSame([$this->option($multiple, 0), $this->option($multiple, 2)], $fresh->selected_option_ids);
        $this->assertTrue($fresh->is_marked_for_review);
    }

    public function test_answers_are_refused_after_the_deadline_and_finalizer_submits(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        $aq = $this->items($attempt)[0];

        $this->travelTo($attempt->deadline_at->copy()->addSeconds(30));
        $this->actingAs($student)->postJson(route('attempt.save', $attempt), ['id' => $aq->id, 'rev' => 1, 'selected' => [$this->option($aq, 1)]])
            ->assertStatus(409);
        $this->assertNull($aq->fresh()->selected_option_ids);

        $this->artisan('exams:finalize')->assertSuccessful();
        $attempt->refresh();
        $this->assertSame('auto_submitted', $attempt->status);
        $this->assertSame('timeout', $attempt->submit_reason);
    }

    public function test_scoring_negative_marking_and_publication_visibility(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        [$single, $multiple, $wrong, $long] = $this->items($attempt);
        $save = fn (array $data) => $this->actingAs($student)->postJson(route('attempt.save', $attempt), $data)->assertOk();

        $save(['id' => $single->id, 'rev' => 1, 'selected' => [$this->option($single, 1)]]);                 // correct  +1
        $save(['id' => $multiple->id, 'rev' => 1, 'selected' => [$this->option($multiple, 0)]]);             // partial = wrong −0.25
        $save(['id' => $wrong->id, 'rev' => 1, 'selected' => [$this->option($wrong, 1)]]);                   // wrong −0.25
        $save(['id' => $long->id, 'rev' => 1, 'text' => 'My essay']);                                        // pending

        $this->actingAs($student)->postJson(route('attempt.submit', $attempt))->assertOk();
        // Submitting twice is harmless.
        $this->actingAs($student)->postJson(route('attempt.submit', $attempt))->assertOk();

        $attempt->refresh();
        $this->assertSame('submitted', $attempt->status);
        $this->assertSame('evaluating', $attempt->result_status, 'Long answer still needs marking.');
        $this->assertEquals(0.5, (float) $attempt->score);
        $this->assertSame(1, $attempt->pending_evaluation_count);

        // Students never see an unpublished result.
        $this->actingAs($student)->get(route('student.results.show', $attempt))->assertForbidden();
        $this->actingAs($student)->get(route('student.results.script', $attempt))->assertForbidden();

        // The assigned examiner marks the long answer (validated against the maximum).
        $examiner = $this->makeUser(User::ROLE_EXAMINER);
        $exam->staff()->attach($examiner->id, ['role' => 'examiner']);
        $this->actingAs($this->makeUser(User::ROLE_INVIGILATOR))->put(route('evaluation.mark', $long), ['marks' => 4])->assertForbidden();
        $this->actingAs($student)->put(route('evaluation.mark', $long), ['marks' => 4])->assertForbidden();
        $this->actingAs($examiner)->put(route('evaluation.mark', $long), ['marks' => 9])->assertSessionHasErrors('marks');
        $this->actingAs($examiner)->put(route('evaluation.mark', $long), ['marks' => 3, 'comment' => 'Fair'])->assertSessionHasNoErrors();
        $attempt->refresh();
        $this->assertEquals(3.5, (float) $attempt->score);
        $this->assertSame('under_review', $attempt->result_status);

        // Examiners cannot publish; an administrator can.
        $this->actingAs($examiner)->post(route('results.action', $attempt), ['action' => 'publish']);
        $this->assertNotSame('published', $attempt->fresh()->result_status);

        $admin = $this->makeUser(User::ROLE_ADMIN);
        $this->actingAs($admin)->post(route('results.action', $attempt), ['action' => 'publish'])->assertSessionHasNoErrors();
        $this->assertSame('published', $attempt->fresh()->result_status);

        $this->actingAs($student)->get(route('student.results.show', $attempt))->assertOk()->assertSee('3.5');
        // The answer sheet carries the key, so it waits until the examination window has closed.
        $this->actingAs($student)->get(route('student.results.script', $attempt))->assertForbidden();
        $this->travelTo($exam->ends_at->copy()->addMinute());
        $this->actingAs($student)->get(route('student.results.script', $attempt))->assertOk();
    }

    public function test_answers_left_marked_for_review_are_not_scored(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        [$single, $multiple, $wrong, $long] = $this->items($attempt);
        $save = fn (array $data) => $this->actingAs($student)->postJson(route('attempt.save', $attempt), $data)->assertOk();

        // Chosen and then saved (Save & Next): scored.
        $save(['id' => $single->id, 'rev' => 1, 'selected' => [$this->option($single, 1)], 'review' => true]);
        $save(['id' => $single->id, 'rev' => 2, 'review' => false]);
        // Chosen but left marked for review: not scored – no marks, and no negative marks for a wrong one.
        $save(['id' => $multiple->id, 'rev' => 1, 'selected' => [$this->option($multiple, 0), $this->option($multiple, 2)], 'review' => true]);
        $save(['id' => $wrong->id, 'rev' => 1, 'selected' => [$this->option($wrong, 1)], 'review' => true]);
        $save(['id' => $long->id, 'rev' => 1, 'text' => 'An essay that was never saved', 'review' => true]);

        $this->actingAs($student)->postJson(route('attempt.submit', $attempt))->assertOk();
        $attempt->refresh();

        $this->assertEquals(1.0, (float) $attempt->score);
        $this->assertSame(0, $attempt->pending_evaluation_count, 'An unsaved written answer is not queued for marking.');
        $this->assertSame(1, $attempt->answered_count);
        $this->assertSame(3, $attempt->unanswered_count);
        $this->assertEquals(0.0, (float) $wrong->fresh()->awarded_marks);
        $this->assertNull($wrong->fresh()->is_correct);
        // The answer itself is kept for staff to see.
        $this->assertStringContainsString('never saved', (string) $long->fresh()->answer_text);

        // An examiner cannot award marks to it.
        $this->actingAs($this->makeUser(User::ROLE_EXAMINER))->put(route('evaluation.mark', $long), ['marks' => 3]);
        $this->assertEquals(0.0, (float) $long->fresh()->awarded_marks);
        $this->assertEquals(1.0, (float) $attempt->fresh()->score);
    }

    public function test_recalculation_after_answer_key_change(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        [$single] = $this->items($attempt);
        $this->actingAs($student)->postJson(route('attempt.save', $attempt), ['id' => $single->id, 'rev' => 1, 'selected' => [$this->option($single, 0)]]);
        $this->actingAs($student)->postJson(route('attempt.submit', $attempt));
        $this->assertEquals(-0.25, (float) $attempt->fresh()->score);

        // Key corrected to option A → recalculation awards the mark.
        $single->question->options()->update(['is_correct' => false]);
        $single->question->options()->where('id', $this->option($single, 0))->update(['is_correct' => true]);
        app(ResultService::class)->evaluate($attempt->fresh(), null, true);
        $this->assertEquals(1.0, (float) $attempt->fresh()->score);
    }

    public function test_question_attachments_are_served_only_to_the_candidate(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('questions/fig.png', 'PNGDATA');
        $exam = $this->makeExam();
        $exam->paper->questions()->first()->forceFill(['attachment_path' => 'questions/fig.png'])->save();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $other = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);
        $aq = $this->items($attempt)[0];

        $state = $this->actingAs($student)->getJson(route('attempt.state', $attempt))->json();
        $url = route('attempt.attachment', [$attempt, $aq], false);
        $this->assertSame($url, $state['questions'][0]['attachment']);
        $this->assertNull($state['questions'][1]['attachment']);
        $this->actingAs($student)->get($url)->assertOk();
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($student)->get(route('attempt.attachment', [$attempt, $this->items($attempt)[1]]))->assertNotFound();
    }

    public function test_activity_events_are_recorded_and_policy_can_flag(): void
    {
        $exam = $this->makeExam(['max_violations' => 2, 'violation_action' => 'flag']);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->startAttempt($student, $exam);

        foreach ([1, 2] as $seq) {
            $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'tab_hidden', 'sequence' => $seq])->assertOk();
        }
        $attempt->refresh();
        $this->assertSame(2, $attempt->violation_count);
        $this->assertTrue($attempt->flagged);
        $this->assertSame('in_progress', $attempt->status, 'Flag policy never ends the exam.');

        $this->actingAs($student)->postJson(route('attempt.event', $attempt), ['type' => 'rm -rf', 'sequence' => 3])->assertStatus(422);
    }
}
