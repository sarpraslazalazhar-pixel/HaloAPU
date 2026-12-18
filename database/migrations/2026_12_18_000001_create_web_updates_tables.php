<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_updates', function (Blueprint $table) {
            $table->id();
            $table->string('version', 50)->nullable();
            $table->string('title', 150);
            $table->string('summary', 500)->nullable();
            $table->json('features');
            $table->string('image_path', 255)->nullable();
            $table->string('target_audience', 20)->default('all')->index();
            $table->boolean('show_popup')->default(true);
            $table->boolean('is_published')->default(true)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('web_update_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('web_update_id')->constrained('web_updates')->cascadeOnDelete();
            $table->string('reader_type', 20);
            $table->unsignedBigInteger('reader_id');
            $table->timestamp('read_at');

            $table->unique(['web_update_id', 'reader_type', 'reader_id'], 'web_update_reads_unique');
            $table->index(['reader_type', 'reader_id'], 'web_update_reads_reader_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_update_reads');
        Schema::dropIfExists('web_updates');
    }
};
