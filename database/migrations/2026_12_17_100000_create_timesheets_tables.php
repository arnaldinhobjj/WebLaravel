<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Timesheets live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * A weekly timesheet per person, with the hours for each day, sent to
     * their manager to approve.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('week_starts_on');
            $table->string('status', 10)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'week_starts_on']);
            $table->index(['status', 'week_starts_on']);
        });

        Schema::connection($this->getConnection())->create('timesheet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('timesheet_id')->constrained('timesheets')->cascadeOnDelete();
            $table->date('worked_on');
            $table->decimal('hours', 4, 2);
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->unique(['timesheet_id', 'worked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('timesheet_entries');
        Schema::connection($this->getConnection())->dropIfExists('timesheets');
    }
};
