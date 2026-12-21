<?php

namespace Database\Factories;

use App\Models\AiMarkSuggestion;
use App\Models\AiProvider;
use App\Models\AttemptQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiMarkSuggestion>
 */
class AiMarkSuggestionFactory extends Factory
{
    /**
     * A suggestion that waits for the examiner. Create it with forAnswer().
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_provider_id' => AiProvider::factory(),
            'model' => 'test-model',
            'status' => AiMarkSuggestion::STATUS_READY,
            'suggested_marks' => 3,
            'confidence' => 0.8,
            'rationale' => 'Covers three of the four key points.',
            'criteria' => [['criterion' => 'Key points', 'awarded' => 3, 'available' => 4, 'comment' => 'One is missing.', 'evidence' => 'Osmosis']],
        ];
    }

    public function forAnswer(AttemptQuestion $answer): static
    {
        return $this->state(['attempt_question_id' => $answer->id, 'answer_hash' => AiMarkSuggestion::hashOf($answer)]);
    }
}
