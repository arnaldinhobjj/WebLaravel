<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Skills live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The skills a team needs (driving the reach truck, running payroll)
     * and how well each person can do them.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('skills', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('category', 60)->nullable();
            $table->string('description', 300)->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('user_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->foreignId('assessed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('assessed_on');
            $table->timestamps();
            $table->unique(['user_id', 'skill_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('user_skills');
        Schema::connection($this->getConnection())->dropIfExists('skills');
    }
};
