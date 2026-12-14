<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/** What candidates see around an examination: instructions, status labels and the submission summary. */
class StudentPagesTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function start(User $student, $exam): ExamAttempt
    {
        $this->actingAs($student)->post(route('student.exam.start', $exam), ['confirm_identity' => 1, 'agree' => 1])->assertRedirect();

        return ExamAttempt::where('user_id', $student->id)->where('exam_id', $exam->id)->firstOrFail();
    }

    public function test_paper_instructions_are_formatted_and_exam_instructions_are_added(): void
    {
        $paper = $this->makePaper(['instructions' => '<p>Answer <strong>all</strong> questions.</p><script>alert(1)</script>']);
        $exam = $this->makeExam(['instructions' => "Bring your card.\nNo phones."], $paper);
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);

        $this->actingAs($student)->get(route('student.exam.show', $exam))->assertOk()
            ->assertSee('Answer <strong>all</strong> questions.', false)
            ->assertDontSee('&lt;strong&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Bring your card.')->assertSee('No phones.');
    }

    public function test_the_submission_summary_separates_answers_still_marked_for_review(): void
    {
        $exam = $this->makeExam();
        $student = $this->makeUser(User::ROLE_STUDENT);
        $this->register($student, $exam);
        $attempt = $this->start($student, $exam);
        $items = $attempt->attemptQuestions()->with('question.options')->orderBy('position')->get();
        $save = fn ($aq, bool $review, int $rev = 1) => $this->actingAs($student)->postJson(route('attempt.save', $attempt),
            ['id' => $aq->id, 'rev' => $rev, 'selected' => [$aq->question->options->first()->id], 'review' => $review])->assertOk();
        $save($items[0], false);
        $save($items[1], true);
        $this->actingAs($student)->postJson(route('attempt.submit', $attempt))->assertOk();

        $this->actingAs($student)->get(route('attempt.finished', $attempt))->assertOk()
            ->assertSeeInOrder(['Questions', '4', 'Saved', '1', 'Marked for review', '1', 'Not answered', '2'])
            ->assertSee('1 answer was still marked for review when the examination was submitted and is not scored.');
    }

    public function test_ended_and_missed_examinations_are_labelled_as_such(): void
    {
        $student = $this->makeUser(User::ROLE_STUDENT);
        // Started, but the time ran out and the scheduler has not run yet.
        $sat = $this->makeExam(['title' => 'Sat exam', 'starts_at' => now()->subMinutes(30), 'duration_minutes' => 20]);
        $this->register($student, $sat);
        $this->travelTo(now()->subMinutes(25));
        $attempt = $this->start($student, $sat);
        $this->travelBack();
        $this->assertTrue($attempt->fresh()->isInProgress());
        // Never started, and it has ended.
        $missed = $this->makeExam(['title' => 'Missed exam', 'starts_at' => now()->subDay(), 'duration_minutes' => 60]);
        $this->register($student, $missed);

        $page = $this->actingAs($student)->get(route('student.exams'))->assertOk();
        $this->assertFalse($attempt->fresh()->isInProgress(), 'Opening the page submits the expired attempt.');
        $this->assertSame('timeout', $attempt->fresh()->submit_reason);
        $page->assertDontSee('In progress')->assertDontSee('>Continue<', false)->assertSee('Submitted')->assertSee('Missed');

        $this->actingAs($student)->get(route('student.exam.show', $sat))->assertSee('You have already submitted this examination.');
        $this->actingAs($student)->get(route('student.exam.show', $missed))->assertSee('You did not sit this examination.');
    }
}
