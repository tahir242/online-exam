<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Camera alerts are now ordinary activity events under the examination's activity policy (warn after,
 * action after, action), so the separate camera policy settings are no longer used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn(['camera_counts_as_violation', 'camera_max_alerts']);
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->boolean('camera_counts_as_violation')->default(false)->after('camera_evidence');
            $table->unsignedSmallInteger('camera_max_alerts')->default(0)->after('camera_counts_as_violation');
        });
    }
};
