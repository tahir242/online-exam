<?php

use App\Services\Ai\Drivers\AnthropicDriver;
use App\Services\Ai\Drivers\GeminiDriver;
use App\Services\Ai\Drivers\GrokDriver;
use App\Services\Ai\Drivers\OllamaDriver;
use App\Services\Ai\Drivers\OpenAiDriver;

/*
 * Generative AI providers. Keys, models and switches are managed in Settings → AI and stored in the
 * database (API keys encrypted). To support another provider: write a class implementing
 * App\Services\Ai\AiDriver, register it under "drivers", add a preset under "providers" and run
 * `php artisan db:seed --class=AiProviderSeeder`.
 */
return [

    'drivers' => [
        'ollama' => OllamaDriver::class,
        'openai' => OpenAiDriver::class,
        'anthropic' => AnthropicDriver::class,
        'gemini' => GeminiDriver::class,
        'grok' => GrokDriver::class,
    ],

    /*
     * Initial rows of the ai_providers table. All start disabled. A blank default model is chosen in
     * the settings from the models the connection test finds.
     */
    'providers' => [
        'ollama' => ['name' => 'Ollama (self-hosted)', 'driver' => 'ollama', 'base_url' => 'http://127.0.0.1:11434', 'default_model' => null, 'timeout_seconds' => 300],
        'openai' => ['name' => 'OpenAI', 'driver' => 'openai', 'base_url' => 'https://api.openai.com/v1', 'default_model' => null, 'timeout_seconds' => 120],
        'anthropic' => ['name' => 'Anthropic', 'driver' => 'anthropic', 'base_url' => 'https://api.anthropic.com/v1', 'default_model' => 'claude-opus-5-5', 'timeout_seconds' => 180],
        'gemini' => ['name' => 'Google Gemini', 'driver' => 'gemini', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta', 'default_model' => null, 'timeout_seconds' => 120],
        'grok' => ['name' => 'Grok (xAI)', 'driver' => 'grok', 'base_url' => 'https://api.grok.com/v1', 'default_model' => null, 'timeout_seconds' => 120],
    ],

];
