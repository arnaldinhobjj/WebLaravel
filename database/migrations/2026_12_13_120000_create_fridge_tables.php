<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fridges live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Fridges and freezers with the range they must stay in, and the daily
     * temperature readings taken from them.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('fridges', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('kind', 20)->default('fridge');
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->decimal('min_c', 4, 1);
            $table->decimal('max_c', 4, 1);
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('fridge_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fridge_id')->constrained('fridges')->cascadeOnDelete();
            $table->timestamp('taken_at');
            $table->decimal('temperature_c', 4, 1);
            $table->boolean('in_range');
            $table->string('action', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['fridge_id', 'taken_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('fridge_readings');
        Schema::connection($this->getConnection())->dropIfExists('fridges');
    }
};
