<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::create('faq_articles', static function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('summary')->nullable();
            $table->longText('content');
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_published')->default(false)->index();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamps();

            $table->index(['is_published', 'category_id']);
        });

        // One row per (article, visitor fingerprint): lets the view counter ignore reloads inside a time window.
        Schema::create('faq_article_views', static function (Blueprint $table): void {
            $table->foreignId('faq_article_id')->constrained('faq_articles')->cascadeOnDelete();
            $table->string('visitor_hash', 40);
            $table->timestamp('viewed_at');

            $table->primary(['faq_article_id', 'visitor_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_article_views');
        Schema::dropIfExists('faq_articles');
    }
};
