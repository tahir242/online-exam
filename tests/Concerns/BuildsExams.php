<?php

namespace Tests\Concerns;

use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamRegistration;
use App\Models\Paper;
use App\Models\Question;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

/** Minimal, explicit fixtures for exam-engine tests (no demo seeder). */
trait BuildsExams
{
    protected function seedRoles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    protected function makeUser(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    /**
     * Paper: Q1 single (key B), Q2 multiple (keys A+C), Q3 single (key A), Q4 long. 1 mark each MCQ
     * (0.25 negative), 4 marks for the long question.
     */
    protected function makePaper(array $attributes = []): Paper
    {
        $paper = Paper::forceCreate($attributes + [
            'title' => 'Test paper', 'code' => 'TP-'.uniqid(), 'version' => 1, 'duration_minutes' => 60,
            'shuffle_questions' => false, 'shuffle_options' => false, 'total_marks' => 7, 'status' => Paper::STATUS_APPROVED,
        ]);
        $section = $paper->sections()->create(['title' => 'Section A', 'sort_order' => 0]);
        $specs = [
            ['mcq_single', 'Single choice?', ['A1', 'B1', 'C1'], [1]],
            ['mcq_multiple', 'Multiple choice?', ['A2', 'B2', 'C2', 'D2'], [0, 2]],
            ['mcq_single', 'Another single?', ['A3', 'B3'], [0]],
            ['long', 'Explain something.', [], []],
        ];
        foreach ($specs as $i => [$type, $body, $options, $keys]) {
            $q = Question::forceCreate([
                'paper_id' => $paper->id, 'paper_section_id' => $section->id, 'sort_order' => $i,
                'type' => $type, 'body' => '<p>'.$body.'</p>',
                'marks' => $type === 'long' ? 4 : 1, 'negative_marks' => $type === 'long' ? 0 : 0.25,
                'expected_answer' => $type === 'long' ? 'Model answer' : null, 'allow_partial_marks' => $type === 'long',
            ]);
            foreach ($options as $j => $text) {
                $q->options()->create(['body' => $text, 'is_correct' => in_array($j, $keys, true), 'sort_order' => $j]);
            }
        }

        return $paper;
    }

    protected function makeExam(array $attributes = [], ?Paper $paper = null): Exam
    {
        $paper ??= $this->makePaper();
        $starts = $attributes['starts_at'] ?? now()->subMinutes(5);
        $duration = $attributes['duration_minutes'] ?? 60;

        return Exam::forceCreate($attributes + [
            'title' => 'Test exam', 'code' => 'EX-'.uniqid(), 'paper_id' => $paper->id, 'course_id' => Course::firstOrCreate(['code' => 'TEST-1'], ['name' => 'Test course', 'is_active' => true])->id,
            'mode' => 'online', 'starts_at' => $starts, 'ends_at' => $starts->copy()->addMinutes($duration), 'duration_minutes' => $duration,
            'timing_mode' => 'fixed_window', 'max_attempts' => 1, 'negative_marking' => true, 'floor_score_at_zero' => false,
            'registration_requires_approval' => false, 'result_policy' => 'manual', 'allow_answer_review' => true,
            'require_fullscreen' => false, 'violation_warning_threshold' => 1, 'max_violations' => 0, 'violation_action' => 'record',
            'status' => 'scheduled',
        ]);
    }

    protected function register(User $student, Exam $exam): ExamRegistration
    {
        return ExamRegistration::create(['exam_id' => $exam->id, 'user_id' => $student->id, 'status' => 'approved', 'approved_at' => now()]);
    }
}
