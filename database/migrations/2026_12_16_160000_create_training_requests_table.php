<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training requests live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Requests for training: what, why and what it costs; the manager's
     * decision; and, once booked, the date and the training record made
     * when it's done.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('training_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('training_course_id')->nullable()->constrained('training_courses')->nullOnDelete();
            $table->string('title', 150)->nullable();
            $table->string('provider', 120)->nullable();
            $table->decimal('cost', 10, 2)->nullable();
            $table->date('wanted_by')->nullable();
            $table->text('reason');
            $table->string('status', 10)->default('pending');
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->date('booked_on')->nullable();
            $table->foreignId('booked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('training_record_id')->nullable()->constrained('training_records')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('training_requests');
    }
};
