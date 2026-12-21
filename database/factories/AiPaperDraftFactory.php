<?php

namespace Database\Factories;

use App\Models\AiPaperDraft;
use App\Models\AiProvider;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiPaperDraft>
 */
class AiPaperDraftFactory extends Factory
{
    /**
     * A queued draft for a new paper with two single-answer questions.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'ai_provider_id' => AiProvider::factory(),
            'model' => 'test-model',
            'status' => AiPaperDraft::STATUS_QUEUED,
            'prompt' => 'Introductory chemistry for first-year students.',
            'parameters' => [
                'paper' => ['title' => 'Chemistry', 'code' => 'CHEM-'.fake()->unique()->numberBetween(1, 99999), 'duration_minutes' => 30, 'total_marks' => 2],
                'sections' => [['title' => 'Section A', 'instructions' => null, 'pick_count' => null,
                    'rows' => [['type' => 'mcq_single', 'count' => 2, 'marks' => 1, 'options' => 3]]]],
                'difficulty' => ['easy' => 50, 'medium' => 50, 'hard' => 0],
                'topics' => [],
            ],
            'question_count' => 2,
        ];
    }
}
