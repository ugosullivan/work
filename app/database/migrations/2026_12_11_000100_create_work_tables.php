<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "jobs" is Laravel's queue table, so employers live in work_jobs.
        Schema::create('work_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('hourly_rate', 10, 4)->nullable();
            $table->unsignedSmallInteger('default_break_minutes')->default(0);
            $table->boolean('paid_breaks')->default(false);
            $table->unsignedSmallInteger('reminder_minutes')->default(20);
            $table->json('deductions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('work_jobs')->cascadeOnDelete();
            $table->date('date')->index();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->dateTime('actual_starts_at')->nullable();
            $table->dateTime('actual_ends_at')->nullable();
            $table->unsignedSmallInteger('actual_break_minutes')->nullable();
            $table->string('status', 20)->default('scheduled')->index();
            $table->decimal('rate', 10, 4)->nullable();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->string('source', 10)->default('manual');
            $table->unsignedInteger('scheduled_minutes')->default(0);
            $table->unsignedInteger('actual_minutes')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['job_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('work_jobs');
    }
};
