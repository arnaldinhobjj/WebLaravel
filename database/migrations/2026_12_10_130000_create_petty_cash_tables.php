<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Petty cash lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Petty cash tins and their ledger: money spent, top-ups, and cash counts.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('petty_cash_tins', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedInteger('float_cents');
            $table->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('petty_cash_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('petty_cash_tin_id')->constrained('petty_cash_tins')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->unsignedInteger('amount_cents');
            $table->integer('difference_cents')->nullable();
            $table->string('description', 160)->nullable();
            $table->date('entry_on');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['petty_cash_tin_id', 'entry_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('petty_cash_entries');
        Schema::connection($this->getConnection())->dropIfExists('petty_cash_tins');
    }
};
