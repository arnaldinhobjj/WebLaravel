<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * A course's quiz (multiple-choice questions and the pass mark) and
     * everyone's attempts at it. Passing records the course as done.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('training_courses', function (Blueprint $table) {
            $table->json('quiz_questions')->nullable();
            $table->unsignedTinyInteger('quiz_pass_mark')->nullable();
        });

        Schema::connection($this->getConnection())->create('training_quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('training_course_id')->constrained('training_courses')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->boolean('passed');
            $table->timestamps();
            $table->index(['user_id', 'training_course_id', 'created_at'], 'quiz_attempts_user_course_index');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('training_quiz_attempts');

        Schema::connection($this->getConnection())->table('training_courses', function (Blueprint $table) {
            $table->dropColumn(['quiz_questions', 'quiz_pass_mark']);
        });
    }
};
