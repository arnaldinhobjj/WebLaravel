<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dock bookings live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Loading docks and the slots hauliers book on them for deliveries and
     * collections, with when the vehicle actually arrived and left.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('loading_docks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->boolean('out_of_use')->default(false);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('dock_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loading_dock_id')->constrained('loading_docks')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('haulier', 120);
            $table->string('reference', 60)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('departed_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['loading_dock_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('dock_bookings');
        Schema::connection($this->getConnection())->dropIfExists('loading_docks');
    }
};
