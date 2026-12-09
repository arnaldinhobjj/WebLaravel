<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lone working lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * People working alone: where, until when, and their regular check-ins.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('lone_work_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('location', 120);
            $table->string('activity', 160)->nullable();
            $table->string('phone', 30)->nullable();
            $table->unsignedSmallInteger('check_every_minutes')->default(60);
            $table->dateTime('started_at');
            $table->dateTime('expected_end_at');
            $table->dateTime('last_check_in_at');
            $table->dateTime('ended_at')->nullable();
            $table->foreignId('ended_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('end_note', 200)->nullable();
            $table->timestamps();

            $table->index(['ended_at', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('lone_work_sessions');
    }
};
