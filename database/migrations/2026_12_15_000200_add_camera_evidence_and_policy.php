<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Camera evidence photos and an optional camera policy per examination.
 *
 * - camera_evidence: one still photo is saved when the camera raises an alert (no face, more than one
 *   face, a phone/book/laptop). Stored privately, reviewed by invigilators, pruned after a retention period.
 * - camera_counts_as_violation: camera alerts count toward the examination's activity policy.
 * - camera_max_alerts: submit the attempt automatically after this many camera alerts (0 = never).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->boolean('camera_evidence')->default(false)->after('camera_detect_objects');
            $table->boolean('camera_counts_as_violation')->default(false)->after('camera_evidence');
            $table->unsignedSmallInteger('camera_max_alerts')->default(0)->after('camera_counts_as_violation');
        });

        Schema::create('camera_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attempt_activity_event_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('path')->nullable(); // null once the image is deleted (dismissed or past retention)
            $table->char('sha256', 64);
            $table->unsignedInteger('size');
            $table->string('review', 10)->default('pending'); // pending|confirmed|dismissed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('exam_incident_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('deleted_image_at')->nullable();
            $table->timestamps();
            $table->index(['review', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_snapshots');
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn(['camera_evidence', 'camera_counts_as_violation', 'camera_max_alerts']);
        });
    }
};
