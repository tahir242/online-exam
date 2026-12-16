<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional "looking away" camera alert: the head angle is estimated in the candidate's browser
 * (MediaPipe Face Landmarker); only the alert and its direction are stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->boolean('camera_detect_looking_away')->default(false)->after('camera_detect_objects');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('camera_detect_looking_away');
        });
    }
};
