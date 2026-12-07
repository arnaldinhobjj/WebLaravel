<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Overtime lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Extra hours people claim for a day, at a rate, waiting for a decision.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('overtime_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('worked_on');
            $table->decimal('hours', 4, 2);
            $table->decimal('rate', 3, 1)->default(1.5);
            $table->string('reason', 200);
            $table->string('status', 20)->default('pending');
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 200)->nullable();
            $table->timestamps();

            $table->index(['status', 'worked_on']);
            $table->index(['user_id', 'worked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('overtime_claims');
    }
};
