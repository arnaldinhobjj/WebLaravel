<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Budgets live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * How much each department may spend on purchase orders in a year.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('amount_cents');
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->unique(['department_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('budgets');
    }
};
