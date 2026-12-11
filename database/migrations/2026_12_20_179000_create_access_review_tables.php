<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Access reviews live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Periodic reviews of who has access to a system, one row per account
     * with the reviewer's decision and when a removal or change was made.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('access_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('system', 100);
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->unsignedTinyInteger('repeat_every_months')->nullable();
            $table->string('status', 8);
            $table->date('completed_on')->nullable();
            $table->string('summary', 1000)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        Schema::connection($this->getConnection())->create('access_review_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_review_id')->constrained('access_reviews')->cascadeOnDelete();
            $table->string('account', 150);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('access', 100)->nullable();
            $table->string('decision', 8)->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('actioned_at')->nullable();
            $table->foreignId('actioned_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('access_review_entries');
        Schema::connection($this->getConnection())->dropIfExists('access_reviews');
    }
};
