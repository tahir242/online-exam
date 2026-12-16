<?php

namespace Tests\Feature;

use App\Models\AttemptActivityEvent;
use App\Models\AttemptQuestion;
use App\Models\AuditLog;
use App\Models\ExamAttempt;
use App\Models\ExamIncident;
use App\Models\User;
use App\Services\Exam\ExamRuleException;
use App\Services\Monitoring\MonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/** Invigilators reopening a submitted attempt (for example one submitted by mistake). */
class ReopenAttemptTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    /** A started attempt with its first question answered and saved, then submitted by the candidate. */
    private function submitted(array $exam = []): array
    {
        $exam = $this->makeExam($exam);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $this->actingAs($student)->post(route('student.exam.start', $exam), ['confirm_identity' => 1, 'agree' => 1])->assertRedirect();
        $attempt = ExamAttempt::where('user_id', $student->id)->firstOrFail();
        $aq = AttemptQuestion::where('exam_attempt_id', $attempt->id)->with('question.options')->get()->first(fn ($q) => $q->question->options->isNotEmpty());
        $this->actingAs($student)->postJson(route('attempt.save', $attempt), ['id' => $aq->id, 'rev' => 1, 'selected' => [$aq->question->options->first()->id], 'review' => false])->assertOk();
        $this->actingAs($student)->post(route('attempt.submit', $attempt))->assertOk();

        return [$student, $attempt->fresh(), $aq];
    }

    public function test_reopening_checks_again_under_the_attempt_lock(): void
    {
        [, $attempt] = $this->submitted();
        $admin = $this->makeUser(User::ROLE_ADMIN);

        // The result changes after the invigilator loaded the attempt (for example a mark saved meanwhile).
        ExamAttempt::whereKey($attempt->id)->update(['result_status' => 'published']);

        try {
            app(MonitoringService::class)->reopen($attempt, $admin, 10, 'Submitted by mistake');
            $this->fail('The reopening should have been refused.');
        } catch (ExamRuleException $e) {
            $this->assertSame('The result of this attempt has already been reviewed.', $e->getMessage());
        }
        $this->assertSame('submitted', $attempt->fresh()->status);
    }

    public function test_an_invigilator_reopens_a_submitted_attempt_and_the_candidate_continues(): void
    {
        [$student, $attempt, $aq] = $this->submitted();
        $this->assertSame('submitted', $attempt->status);
        $this->assertNotNull($attempt->evaluated_at, 'Scored at submission.');
        $admin = $this->makeUser(User::ROLE_ADMIN);

        $this->actingAs($admin)->get(route('monitoring.attempt', $attempt))->assertOk()->assertSee('Reopen this attempt');
        $this->actingAs($admin)->post(route('monitoring.reopen', $attempt), ['reason' => 'Submitted by mistake', 'minutes' => 0])
            ->assertSessionHas('success');

        $attempt->refresh();
        $this->assertSame('in_progress', $attempt->status);
        $this->assertNull($attempt->submitted_at);
        $this->assertNull($attempt->score);
        $this->assertSame('pending', $attempt->result_status);
        $this->assertNotNull($aq->fresh()->selected_option_ids, 'Saved answers are kept.');
        $this->assertNull($aq->fresh()->awarded_marks, 'Automatic marks are cleared.');
        $this->assertTrue(AttemptActivityEvent::where('exam_attempt_id', $attempt->id)->where('type', 'reopened')->exists());
        $this->assertTrue(ExamIncident::where('exam_attempt_id', $attempt->id)->where('category', 'reopened')->exists());
        $this->assertTrue(AuditLog::where('event', 'attempt.reopened')->exists());

        // The candidate continues and submits again; the attempt is scored afresh.
        $this->actingAs($student)->get(route('attempt.take', $attempt))->assertOk();
        $this->actingAs($student)->post(route('attempt.submit', $attempt))->assertOk();
        $this->assertSame('submitted', $attempt->fresh()->status);
        $this->assertNotNull($attempt->fresh()->evaluated_at);
    }

    public function test_reopening_after_the_time_is_over_needs_extra_minutes(): void
    {
        [, $attempt] = $this->submitted();
        $attempt->forceFill(['deadline_at' => now()->subMinutes(5)])->save();
        $admin = $this->makeUser(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('monitoring.reopen', $attempt), ['reason' => 'Power cut at seat 4', 'minutes' => 0])->assertSessionHas('error');
        $this->assertSame('submitted', $attempt->fresh()->status);

        $this->actingAs($admin)->post(route('monitoring.reopen', $attempt), ['reason' => 'Power cut at seat 4', 'minutes' => 15])->assertSessionHas('success');
        $attempt->refresh();
        $this->assertSame('in_progress', $attempt->status);
        $this->assertTrue($attempt->deadline_at->between(now()->addMinutes(14), now()->addMinutes(16)));
    }

    public function test_reviewed_ended_or_unauthorised_attempts_cannot_be_reopened(): void
    {
        [$student, $attempt] = $this->submitted();
        $admin = $this->makeUser(User::ROLE_ADMIN);

        $this->actingAs($student)->post(route('monitoring.reopen', $attempt), ['reason' => 'Let me try again'])->assertForbidden();
        $this->actingAs($admin)->post(route('monitoring.reopen', $attempt), [])->assertSessionHasErrors('reason');

        $attempt->forceFill(['result_status' => 'published'])->save();
        $this->actingAs($admin)->post(route('monitoring.reopen', $attempt), ['reason' => 'Submitted by mistake'])->assertSessionHas('error');

        $attempt->forceFill(['result_status' => 'pending', 'status' => 'terminated'])->save();
        $this->actingAs($admin)->get(route('monitoring.attempt', $attempt))->assertDontSee('Reopen this attempt');
        $this->actingAs($admin)->post(route('monitoring.reopen', $attempt), ['reason' => 'Submitted by mistake'])->assertSessionHas('error');
        $this->assertSame('terminated', $attempt->fresh()->status);
    }
}
