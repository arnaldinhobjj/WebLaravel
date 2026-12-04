<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rooms live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Meeting and training rooms, and who has booked them when.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('features', 200)->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('room_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 120);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();

            $table->index(['room_id', 'starts_at']);
            $table->index(['user_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('room_bookings');
        Schema::connection($this->getConnection())->dropIfExists('rooms');
    }
};
