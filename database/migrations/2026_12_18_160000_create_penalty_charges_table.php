<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penalty charges live with the fleet, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Parking tickets, fixed penalties and unpaid tolls sent to the company
     * for its vehicles: who was driving, the discount date and whether it
     * was paid, appealed or passed on to the driver.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('penalty_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->string('registration', 12);
            $table->string('kind', 12);
            $table->string('issuer', 120);
            $table->string('reference', 40);
            $table->date('issued_on');
            $table->string('offence', 200);
            $table->string('location', 150)->nullable();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('discounted_cents')->nullable();
            $table->date('discount_until')->nullable();
            $table->date('due_on')->nullable();
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('open');
            $table->date('paid_on')->nullable();
            $table->unsignedInteger('paid_cents')->nullable();
            $table->boolean('recharged')->default(false);
            $table->string('notes', 1000)->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('penalty_charges');
    }
};
