<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Continuity plans live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * What to do when something big goes wrong, how fast we need to be
     * back up, and each exercise that tested the plan.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('continuity_plans', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('scenario', 1000);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('recovery_hours');
            $table->text('first_steps');
            $table->string('contacts', 1000)->nullable();
            $table->string('fallback', 1000)->nullable();
            $table->unsignedTinyInteger('test_every_months')->default(12);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('continuity_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('continuity_plan_id')->constrained('continuity_plans')->cascadeOnDelete();
            $table->date('tested_on');
            $table->string('kind', 12);
            $table->string('result', 10);
            $table->unsignedSmallInteger('recovered_in_hours')->nullable();
            $table->string('notes', 1000);
            $table->string('lessons', 1000)->nullable();
            $table->foreignId('tested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['continuity_plan_id', 'tested_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('continuity_exercises');
        Schema::connection($this->getConnection())->dropIfExists('continuity_plans');
    }
};
