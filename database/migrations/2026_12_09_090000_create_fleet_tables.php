<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The fleet lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Company vehicles, when their MOT and service fall due, and their mileage.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('registration', 12)->unique();
            $table->string('make_model', 80);
            $table->string('kind', 20);
            $table->string('status', 20)->default('active');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('mot_due_on')->nullable();
            $table->date('service_due_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('vehicle_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->date('read_on');
            $table->unsignedInteger('odometer');
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'read_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('vehicle_readings');
        Schema::connection($this->getConnection())->dropIfExists('vehicles');
    }
};
