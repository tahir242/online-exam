<?php

namespace Database\Factories;

use App\Models\AiProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiProvider>
 */
class AiProviderFactory extends Factory
{
    /**
     * An enabled, keyless Ollama provider.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'name' => 'Test provider',
            'driver' => 'ollama',
            'base_url' => 'http://ai.test',
            'default_model' => 'test-model',
            'timeout_seconds' => 60,
            'is_enabled' => true,
        ];
    }

    /** A hosted provider with a stored API key. */
    public function hosted(string $driver, string $secret = 'sk-test-secret'): static
    {
        return $this->state(['driver' => $driver, 'base_url' => 'https://ai.test/v1'])
            ->afterMaking(fn (AiProvider $provider) => $provider->setSecret($secret));
    }
}
