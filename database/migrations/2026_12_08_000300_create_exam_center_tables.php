<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Physical locations for on-site examinations, their rooms and assigned invigilators. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_centers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150)->unique();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('contact_name', 150)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('contact_email', 190)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('exam_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_center_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('code', 30)->nullable();
            $table->unsignedInteger('capacity')->default(0);
            $table->unsignedInteger('computer_seats')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['exam_center_id', 'name']);
        });

        // Invigilators (and other staff) permanently attached to a center.
        Schema::create('exam_center_staff', function (Blueprint $table) {
            $table->foreignId('exam_center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('invigilator');
            $table->timestamps();
            $table->primary(['exam_center_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_center_staff');
        Schema::dropIfExists('exam_rooms');
        Schema::dropIfExists('exam_centers');
    }
};
