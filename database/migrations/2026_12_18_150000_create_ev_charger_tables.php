<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * EV chargers live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The car park's electric vehicle chargers and who has booked each one when.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('ev_chargers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('location', 120)->nullable();
            $table->decimal('power_kw', 5, 1)->nullable();
            $table->boolean('out_of_use')->default(false);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('ev_charger_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ev_charger_id')->constrained('ev_chargers')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('registration', 12)->nullable();
            $table->timestamps();
            $table->index(['ev_charger_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('ev_charger_bookings');
        Schema::connection($this->getConnection())->dropIfExists('ev_chargers');
    }
};
