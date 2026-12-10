<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Probation lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * One probation per new starter, with its midpoint and end dates, and
     * the reviews their manager holds along the way.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('probations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('midpoint_on');
            $table->date('ends_on');
            $table->string('outcome', 10)->nullable();
            $table->date('closed_on')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['outcome', 'ends_on']);
        });

        Schema::connection($this->getConnection())->create('probation_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('probation_id')->constrained('probations')->cascadeOnDelete();
            $table->string('stage', 10);
            $table->date('held_on');
            $table->string('outcome', 10);
            $table->date('extended_to')->nullable();
            $table->text('notes');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['probation_id', 'held_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('probation_reviews');
        Schema::connection($this->getConnection())->dropIfExists('probations');
    }
};
