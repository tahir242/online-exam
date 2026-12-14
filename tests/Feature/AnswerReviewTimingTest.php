<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/** Answer keys never reach a student while any candidate can still sit the same paper. */
class AnswerReviewTimingTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function makeAttempt(User $student, Exam $exam, array $attributes = []): ExamAttempt
    {
        $reg = $this->register($student, $exam);

        return ExamAttempt::forceCreate($attributes + [
            'exam_id' => $exam->id, 'exam_registration_id' => $reg->id, 'user_id' => $student->id, 'attempt_no' => 1,
            'status' => 'submitted', 'started_at' => now()->subMinutes(10), 'deadline_at' => $exam->ends_at, 'submitted_at' => now(),
            'result_status' => 'published', 'published_at' => now(), 'score' => 1, 'max_score' => 2, 'percentage' => 50,
        ]);
    }

    public function test_early_finisher_with_a_published_result_cannot_see_the_key_until_the_window_closes(): void
    {
        $exam = $this->makeExam(['result_policy' => 'instant']);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $attempt = $this->makeAttempt($student, $exam);

        $this->actingAs($student)->get(route('student.results.show', $attempt))->assertOk()
            ->assertDontSee(route('student.results.script', $attempt))
            ->assertSee('once the examination has closed for every candidate');
        $this->actingAs($student)->get(route('student.results.script', $attempt))->assertForbidden();

        $this->travelTo($exam->ends_at->copy()->addMinute());
        $this->actingAs($student)->get(route('student.results.show', $attempt))->assertOk()
            ->assertSee(route('student.results.script', $attempt))
            ->assertDontSee('once the examination has closed for every candidate');
        $this->actingAs($student)->get(route('student.results.script', $attempt))->assertOk();
    }

    public function test_a_candidate_writing_on_extra_time_keeps_the_key_closed(): void
    {
        $exam = $this->makeExam();
        $done = $this->makeUser(User::ROLE_STUDENT);
        $attempt = $this->makeAttempt($done, $exam);
        $this->makeAttempt($this->makeUser(User::ROLE_STUDENT), $exam, [
            'status' => 'in_progress', 'submitted_at' => null, 'result_status' => 'pending', 'published_at' => null,
            'deadline_at' => $exam->ends_at->copy()->addMinutes(20),
        ]);

        $this->travelTo($exam->ends_at->copy()->addMinutes(5));
        $this->actingAs($done)->get(route('student.results.script', $attempt))->assertForbidden();

        $this->travelTo($exam->ends_at->copy()->addMinutes(21));
        $this->actingAs($done)->get(route('student.results.script', $attempt))->assertOk();
    }

    public function test_a_later_sitting_of_the_same_paper_keeps_the_key_closed(): void
    {
        $paper = $this->makePaper();
        $first = $this->makeExam(['starts_at' => now()->subHours(3)], $paper);
        $later = $this->makeExam(['starts_at' => now()->addDay(), 'status' => 'draft'], $paper);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $attempt = $this->makeAttempt($student, $first);

        $this->actingAs($student)->get(route('student.results.script', $attempt))->assertForbidden();

        // A cancelled sitting does not hold the key back.
        $later->forceFill(['status' => 'cancelled'])->save();
        $this->actingAs($student)->get(route('student.results.script', $attempt))->assertOk();

        // Answer review switched off stays off.
        $first->forceFill(['allow_answer_review' => false])->save();
        $this->actingAs($student)->get(route('student.results.script', $attempt))->assertForbidden();
    }

    public function test_scheduled_publication_cannot_be_before_the_window_closes(): void
    {
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $paper = $this->makePaper();
        $form = [
            'title' => 'Sched', 'code' => 'SCHED-1', 'paper_id' => $paper->id, 'mode' => 'online',
            'starts_at' => now()->addDay()->format('Y-m-d H:i'), 'duration_minutes' => 60, 'timing_mode' => 'fixed_window',
            'max_attempts' => 1, 'result_policy' => 'scheduled', 'violation_warning_threshold' => 1, 'max_violations' => 0,
            'violation_action' => 'record', 'status' => 'draft',
        ];

        $this->actingAs($admin)->post(route('admin.exams.store'), $form + ['result_publish_at' => now()->addDay()->addMinutes(30)->format('Y-m-d H:i')])
            ->assertSessionHasErrors('result_publish_at');
        $this->actingAs($admin)->post(route('admin.exams.store'), $form + ['result_publish_at' => now()->addDay()->addHours(2)->format('Y-m-d H:i')])
            ->assertSessionHasNoErrors();
    }
}
