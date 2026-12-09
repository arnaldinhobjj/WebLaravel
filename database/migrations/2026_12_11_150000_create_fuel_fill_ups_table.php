<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fleet data lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Fuel put in a vehicle: how much, what it cost and the odometer at the
     * pump, so the vehicle page can show miles per gallon and monthly spend.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('fuel_fill_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('filled_on');
            $table->decimal('litres', 7, 2);
            $table->unsignedInteger('cost_cents');
            $table->unsignedInteger('odometer')->nullable();
            $table->boolean('full_tank')->default(true);
            $table->timestamps();
            $table->index(['vehicle_id', 'filled_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('fuel_fill_ups');
    }
};
