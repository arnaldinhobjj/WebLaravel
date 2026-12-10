<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Safety stations live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Eyewash stations, drench showers and spill kits, with the expiry date
     * of what's in them, and their weekly or monthly checks.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('safety_stations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('kind', 20);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120);
            $table->date('expires_on')->nullable();
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('safety_station_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('safety_station_id')->constrained('safety_stations')->cascadeOnDelete();
            $table->date('checked_on');
            $table->boolean('passed');
            $table->json('faults')->nullable();
            $table->string('notes', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['safety_station_id', 'checked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('safety_station_checks');
        Schema::connection($this->getConnection())->dropIfExists('safety_stations');
    }
};
