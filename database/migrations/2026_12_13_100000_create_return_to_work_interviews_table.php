<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Interviews live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * A return-to-work interview held after a spell of sick leave: one per
     * leave request.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('return_to_work_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->unique()->constrained('leave_requests')->cascadeOnDelete();
            $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('held_on');
            $table->boolean('fit_for_work')->default(true);
            $table->string('adjustments', 300)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('return_to_work_interviews');
    }
};
