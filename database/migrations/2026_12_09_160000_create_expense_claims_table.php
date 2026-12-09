<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Expenses live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Money people spent for work and want back, waiting for a decision.
     * Receipts are attachments (attachable_type "expense").
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('spent_on');
            $table->string('category', 30);
            $table->unsignedInteger('amount_cents');
            $table->string('merchant', 120)->nullable();
            $table->string('description', 200);
            $table->string('status', 20)->default('pending');
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 200)->nullable();
            $table->timestamps();

            $table->index(['status', 'spent_on']);
            $table->index(['user_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('expense_claims');
    }
};
