<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Examination scheduling and delivery:
 *   exams ─n:m─ exam_centers (exam_venues)
 *   exams ─1:n─ exam_registrations (eligibility; center, room, seat)
 *   exam_registrations ─1:n─ exam_attempts ─1:n─ attempt_questions (delivered question + answer + marks)
 * Results live on exam_attempts and are only visible to students once result_status = published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('code', 40)->unique();
            $table->foreignId('paper_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('academic_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode', 10)->default('onsite'); // online|onsite
            $table->timestamp('starts_at');   // window opens (UTC)
            $table->timestamp('ends_at');     // window closes (UTC)
            $table->unsignedInteger('duration_minutes');
            // per_candidate: deadline = min(start + duration, ends_at); fixed_window: everyone ends at ends_at
            $table->string('timing_mode', 20)->default('per_candidate');
            $table->text('instructions')->nullable();
            $table->unsignedTinyInteger('max_attempts')->default(1);
            $table->decimal('passing_marks', 10, 2)->nullable();
            $table->boolean('negative_marking')->default(true);
            $table->boolean('floor_score_at_zero')->default(false);
            $table->boolean('registration_requires_approval')->default(false);
            $table->string('result_policy', 30)->default('manual'); // instant|manual|scheduled|after_verification
            $table->timestamp('result_publish_at')->nullable();
            $table->boolean('allow_answer_review')->default(false);
            $table->boolean('require_fullscreen')->default(false);
            $table->unsignedSmallInteger('violation_warning_threshold')->default(1);
            $table->unsignedSmallInteger('max_violations')->default(0); // 0 = unlimited
            $table->string('violation_action', 20)->default('record'); // record|flag|auto_submit
            $table->string('status', 20)->default('draft'); // draft|scheduled|cancelled|archived
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'starts_at']);
            $table->index('ends_at');
        });

        Schema::create('exam_venues', function (Blueprint $table) {
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_center_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->primary(['exam_id', 'exam_center_id']);
            $table->index('exam_center_id');
        });

        Schema::create('exam_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20); // invigilator|examiner
            $table->foreignId('exam_center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('exam_room_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['exam_id', 'user_id', 'role']);
            $table->index(['user_id', 'role']);
        });

        Schema::create('exam_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('approved'); // pending|approved|cancelled
            $table->foreignId('exam_center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('exam_room_id')->nullable()->constrained()->nullOnDelete();
            $table->string('seat_no', 20)->nullable();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->unique(['exam_id', 'user_id']);
            $table->index(['exam_id', 'status']);
            $table->index(['user_id', 'status']);
            $table->index('exam_center_id');
        });

        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_registration_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('attempt_no')->default(1);
            $table->string('status', 20)->default('in_progress'); // in_progress|submitted|auto_submitted|terminated
            $table->timestamp('started_at');
            $table->timestamp('deadline_at')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->string('submit_reason', 30)->nullable(); // student|timeout|violations|invigilator
            $table->timestamp('last_seen_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->unsignedInteger('violation_count')->default(0);
            $table->boolean('flagged')->default(false);
            $table->unsignedInteger('answered_count')->default(0);
            $table->unsignedInteger('question_count')->default(0);
            $table->decimal('score', 10, 2)->nullable();
            $table->decimal('max_score', 10, 2)->nullable();
            $table->decimal('percentage', 6, 2)->nullable();
            $table->unsignedInteger('correct_count')->nullable();
            $table->unsignedInteger('incorrect_count')->nullable();
            $table->unsignedInteger('unanswered_count')->nullable();
            $table->unsignedInteger('pending_evaluation_count')->default(0);
            $table->boolean('passed')->nullable();
            $table->string('result_status', 20)->default('pending'); // pending|evaluating|under_review|verified|approved|published|withheld
            $table->timestamp('evaluated_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('verification_code', 20)->nullable()->unique(); // printed on published results
            $table->string('result_note')->nullable();
            $table->timestamps();
            $table->unique(['exam_id', 'user_id', 'attempt_no']);
            $table->index(['exam_id', 'status']);
            $table->index(['exam_id', 'result_status']);
            $table->index(['user_id', 'result_status']);
            $table->index(['status', 'deadline_at']);
        });

        Schema::create('attempt_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->foreignId('paper_section_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('position');
            $table->json('option_order')->nullable();
            $table->decimal('marks', 8, 2);
            $table->decimal('negative_marks', 8, 2)->default(0);
            $table->json('selected_option_ids')->nullable();
            $table->text('answer_text')->nullable();
            $table->boolean('is_marked_for_review')->default(false);
            $table->timestamp('answered_at')->nullable();
            $table->unsignedInteger('revision')->default(0); // client save counter (stale writes rejected)
            $table->boolean('is_correct')->nullable();
            $table->decimal('awarded_marks', 8, 2)->nullable();
            $table->foreignId('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('evaluated_at')->nullable();
            $table->text('examiner_comment')->nullable();
            $table->timestamps();
            $table->unique(['exam_attempt_id', 'question_id']);
            $table->index(['exam_attempt_id', 'position']);
            $table->index('question_id');
        });

        Schema::create('answer_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stage', 20); // auto|marking|moderation|recalculation
            $table->decimal('previous_marks', 8, 2)->nullable();
            $table->decimal('awarded_marks', 8, 2)->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('attempt_activity_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->index();
            $table->foreignId('user_id')->index();
            $table->string('type', 30);
            $table->unsignedInteger('sequence')->default(0);
            $table->json('meta')->nullable();
            $table->timestamp('client_time')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['exam_attempt_id', 'created_at']);
        });

        Schema::create('exam_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->string('severity', 10)->default('low');
            $table->string('category', 40)->default('other');
            $table->text('description');
            $table->string('action_taken', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['exam_incidents', 'attempt_activity_events', 'answer_evaluations', 'attempt_questions',
            'exam_attempts', 'exam_registrations', 'exam_staff', 'exam_venues', 'exams'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
