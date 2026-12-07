<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The mailroom lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Parcels and letters that arrive at reception for someone, until they
     * are collected.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('parcels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('size', 20);
            $table->string('carrier', 60)->nullable();
            $table->string('tracking', 80)->nullable();
            $table->string('sender', 120)->nullable();
            $table->string('shelf', 40)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamp('received_at');
            $table->foreignId('received_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('collected_at')->nullable();
            $table->string('collected_by', 120)->nullable();
            $table->foreignId('handed_over_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['collected_at', 'received_at']);
            $table->index(['user_id', 'collected_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('parcels');
    }
};
