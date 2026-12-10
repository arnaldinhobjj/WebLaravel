<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The pulse survey lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * A weekly 1–5 pulse. Answers carry no name and no time, and a random
     * id rather than a running number, so their order can't be matched to
     * who answered; a separate list of who has answered which week stops
     * anyone answering twice.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('pulse_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('week_start');
            $table->unsignedTinyInteger('score');
            $table->string('comment', 500)->nullable();
            $table->index('week_start');
        });

        Schema::connection($this->getConnection())->create('pulse_submissions', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('week_start');
            $table->primary(['user_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('pulse_submissions');
        Schema::connection($this->getConnection())->dropIfExists('pulse_answers');
    }
};
