<?php

use Database\Seeders\AiProviderSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generative AI:
 *   ai_providers         connection settings (API keys encrypted with the APP_KEY)
 *   ai_paper_drafts      generated questions waiting for a person to review and add to a paper
 *   ai_mark_suggestions  suggested marks for subjective answers; never counted as marks themselves
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 100);
            $table->string('driver', 40);
            $table->string('base_url');
            $table->text('api_key')->nullable();              // encrypted
            $table->string('default_model', 150)->nullable();
            $table->unsignedSmallInteger('timeout_seconds')->default(120);
            $table->boolean('is_enabled')->default(false);
            $table->json('available_models')->nullable();     // found by the last successful connection test
            $table->boolean('last_test_ok')->nullable();
            $table->string('last_test_message', 500)->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_paper_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paper_id')->nullable()->constrained()->nullOnDelete(); // destination paper, or the paper created
            $table->foreignId('ai_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 150);
            $table->string('status', 20)->default('queued')->index(); // queued|processing|ready|failed|applied|discarded
            $table->mediumText('prompt');
            $table->json('parameters');                       // paper details, sections, difficulty, topics
            $table->json('questions')->nullable();            // generated questions, each with its slot number
            $table->unsignedInteger('question_count');        // requested
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('ai_mark_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 150);
            $table->string('status', 20)->default('queued'); // queued|processing|ready|failed|accepted|changed|dismissed
            $table->string('answer_hash', 64);                // the answer the suggestion was made for
            $table->decimal('suggested_marks', 8, 2)->nullable();
            $table->decimal('confidence', 4, 3)->nullable();  // 0–1, reported by the model
            $table->text('rationale')->nullable();
            $table->json('criteria')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('error', 500)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['attempt_question_id', 'status']);
        });

        // Upgrades run only `migrate`, so the providers are added here as well as by db:seed.
        (new AiProviderSeeder)->run();
    }

    public function down(): void
    {
        foreach (['ai_mark_suggestions', 'ai_paper_drafts', 'ai_providers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
