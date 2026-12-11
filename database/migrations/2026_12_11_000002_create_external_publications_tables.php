<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_author_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('source', 64)->default('alazharpeduli');
            $table->string('author_name', 150);
            $table->string('normalized_author_name', 150);
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['source', 'normalized_author_name'], 'ext_author_aliases_source_norm_unique');
        });

        Schema::create('external_publications', function (Blueprint $table) {
            $table->id();
            $table->string('source', 64)->default('alazharpeduli');
            $table->string('external_key', 180);
            $table->string('slug', 255);
            $table->string('category', 50)->index();
            $table->string('title', 500);
            $table->string('url', 500);
            $table->string('thumbnail_url', 500)->nullable();
            $table->text('excerpt')->nullable();
            $table->json('tags')->nullable();
            $table->string('author_name', 150)->nullable()->index();
            $table->string('normalized_author_name', 150)->nullable()->index();
            $table->foreignId('matched_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('match_source', 32)->nullable();
            $table->date('published_at')->nullable()->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_key'], 'ext_publications_source_key_unique');
            $table->index(['source', 'published_at'], 'ext_publications_source_pub_idx');
            $table->index(['matched_admin_id', 'published_at'], 'ext_publications_admin_pub_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_publications');
        Schema::dropIfExists('external_author_aliases');
    }
};
