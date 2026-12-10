<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gifts live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Gifts and hospitality someone was offered or gave: small ones are just
     * noted, bigger ones wait for a manager, and a declined gift that was
     * received is marked as given back.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('gifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('direction', 10);
            $table->string('kind', 12);
            $table->string('counterparty', 150);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('description', 300);
            $table->unsignedInteger('value_cents');
            $table->date('occurred_on');
            $table->string('reason', 500)->nullable();
            $table->string('status', 10);
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->date('given_back_on')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('gifts');
    }
};
