<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cleaning_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('cleaning_areas')->nullOnDelete();
            $table->uuid('qr_token')->unique();
            $table->string('code', 50)->nullable()->unique();
            $table->string('name');
            $table->string('floor_or_building')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['parent_id', 'sort_order']);
        });

        Schema::create('cleaning_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category', 100)->nullable();
            $table->text('description')->nullable();
            $table->boolean('default_photo_required')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('cleaning_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cleaning_area_id')->constrained('cleaning_areas')->cascadeOnDelete();
            $table->string('title');
            $table->string('frequency', 20)->default('daily');
            $table->json('days_of_week')->nullable();
            $table->json('days_of_month')->nullable();
            $table->time('start_time');
            $table->time('deadline_time');
            $table->unsignedSmallInteger('max_duration_minutes')->nullable();
            $table->foreignId('assigned_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['cleaning_area_id', 'is_active']);
        });

        Schema::create('cleaning_schedule_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cleaning_schedule_id')->constrained('cleaning_schedules')->cascadeOnDelete();
            $table->foreignId('cleaning_task_id')->constrained('cleaning_tasks')->restrictOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_required')->default(true);
            $table->timestamps();

            $table->unique(['cleaning_schedule_id', 'cleaning_task_id'], 'cleaning_schedule_task_unique');
        });

        Schema::create('cleaning_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cleaning_schedule_id')->constrained('cleaning_schedules')->cascadeOnDelete();
            $table->foreignId('cleaning_area_id')->constrained('cleaning_areas')->cascadeOnDelete();
            $table->foreignId('ob_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->date('scheduled_date');
            $table->string('client_submission_id', 64)->nullable()->unique();
            $table->dateTime('scanned_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('status', 30)->default('in_progress');
            $table->string('late_reason', 30)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_offline_submission')->default(false);
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['cleaning_schedule_id', 'scheduled_date'], 'cleaning_log_schedule_date_unique');
            $table->index(['scheduled_date', 'status']);
            $table->index('ob_admin_id');
        });

        Schema::create('cleaning_log_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cleaning_log_id')->constrained('cleaning_logs')->cascadeOnDelete();
            $table->foreignId('cleaning_task_id')->constrained('cleaning_tasks')->restrictOnDelete();
            $table->boolean('is_checked')->default(false);
            $table->dateTime('checked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['cleaning_log_id', 'cleaning_task_id'], 'cleaning_log_item_unique');
        });

        Schema::create('cleaning_log_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cleaning_log_id')->constrained('cleaning_logs')->cascadeOnDelete();
            $table->foreignId('cleaning_task_id')->nullable()->constrained('cleaning_tasks')->nullOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes')->default(0);
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->dateTime('captured_at')->nullable();
            $table->foreignId('uploaded_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cleaning_log_attachments');
        Schema::dropIfExists('cleaning_log_items');
        Schema::dropIfExists('cleaning_logs');
        Schema::dropIfExists('cleaning_schedule_tasks');
        Schema::dropIfExists('cleaning_schedules');
        Schema::dropIfExists('cleaning_tasks');
        Schema::dropIfExists('cleaning_areas');
    }
};
