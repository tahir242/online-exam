<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional on-device camera monitoring per examination (see docs/architecture.md, "On-device vision").
 * Detection runs in the candidate's browser; only event names are stored, never images.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->boolean('camera_monitoring')->default(false)->after('require_fullscreen');
            $table->boolean('camera_detect_objects')->default(false)->after('camera_monitoring');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn(['camera_monitoring', 'camera_detect_objects']);
        });
    }
};
