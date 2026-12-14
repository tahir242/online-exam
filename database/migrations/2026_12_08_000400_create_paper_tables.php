<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Examination papers own their questions:  paper → sections → questions → options.
 * There is no shared question pool. Re-using a question is an explicit copy into another paper.
 *
 * Integrity: once a paper is approved it is immutable. Changes require a new version (a new
 * papers row with the same code and version + 1), so attempts always point at the exact
 * questions that were delivered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('papers', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('code', 40);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('parent_id')->nullable()->constrained('papers')->nullOnDelete(); // previous version / copy source
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->mediumText('instructions')->nullable(); // sanitised HTML
            $table->unsignedInteger('duration_minutes')->default(60);
            $table->decimal('total_marks', 10, 2)->default(0); // declared total, validated against questions
            $table->unsignedInteger('questions_per_candidate')->nullable(); // random subset per candidate
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);
            $table->string('status', 20)->default('draft')->index(); // draft|under_review|approved|archived
            $table->text('review_comment')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['code', 'version']);
            $table->index(['status', 'updated_at']);
        });

        Schema::create('paper_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paper_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->decimal('total_marks', 10, 2)->nullable();  // declared section total (validated)
            $table->unsignedInteger('pick_count')->nullable();   // random subset from this section
            $table->timestamps();
            $table->index(['paper_id', 'sort_order']);
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paper_section_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('type', 20);                    // mcq_single|mcq_multiple|short|long
            $table->mediumText('body');                    // sanitised HTML
            $table->decimal('marks', 8, 2)->default(1);
            $table->decimal('negative_marks', 8, 2)->default(0);
            $table->boolean('allow_partial_marks')->default(true);
            // Answer keys for subjective questions
            $table->text('expected_answer')->nullable();
            $table->mediumText('model_answer')->nullable();
            $table->mediumText('marking_scheme')->nullable();
            $table->text('evaluation_criteria')->nullable();
            $table->mediumText('explanation')->nullable();
            $table->string('attachment_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['paper_id', 'sort_order']);
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->text('body');                          // sanitised HTML
            $table->boolean('is_correct')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['question_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        foreach (['question_options', 'questions', 'paper_sections', 'papers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
