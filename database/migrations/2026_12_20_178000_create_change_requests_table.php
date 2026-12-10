<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Change requests live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Planned changes to systems: what, why, the risk, how to undo it and
     * when, approved before they happen and closed with how they went.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('change_requests', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('system', 100);
            $table->string('kind', 12);
            $table->text('description');
            $table->string('reason', 1000);
            $table->string('risk', 8);
            $table->string('impact', 1000);
            $table->string('rollback_plan', 1000)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12);
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('outcome_note', 1000)->nullable();
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('change_requests');
    }
};
