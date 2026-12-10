<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The knowledge base lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * How-to articles people can search before raising a ticket, and
     * whether readers found each one helpful.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('kb_articles', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('category', 60);
            $table->string('summary', 300)->nullable();
            $table->text('body');
            $table->boolean('is_published')->default(false);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamps();
            $table->index(['is_published', 'category']);
        });

        Schema::connection($this->getConnection())->create('kb_article_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kb_article_id')->constrained('kb_articles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('helpful');
            $table->timestamps();
            $table->unique(['kb_article_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('kb_article_votes');
        Schema::connection($this->getConnection())->dropIfExists('kb_articles');
    }
};
