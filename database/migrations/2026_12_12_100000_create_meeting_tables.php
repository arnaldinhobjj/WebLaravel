<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Meetings live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Meeting minutes: who was there, what was said, and the actions agreed,
     * each with an owner and a due date.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('meetings', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->date('held_on');
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('held_on');
        });

        Schema::connection($this->getConnection())->create('meeting_attendees', function (Blueprint $table) {
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['meeting_id', 'user_id']);
        });

        Schema::connection($this->getConnection())->create('meeting_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->string('description', 300);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['owner_id', 'done_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('meeting_actions');
        Schema::connection($this->getConnection())->dropIfExists('meeting_attendees');
        Schema::connection($this->getConnection())->dropIfExists('meetings');
    }
};
