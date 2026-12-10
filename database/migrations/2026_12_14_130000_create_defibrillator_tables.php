<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Defibrillators live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Defibrillators (AEDs) with the expiry dates of their pads and battery,
     * and the weekly checks that they are ready to use.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('defibrillators', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120);
            $table->string('model', 80)->nullable();
            $table->boolean('outside')->default(false);
            $table->date('pads_expire_on')->nullable();
            $table->date('battery_expires_on')->nullable();
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('defibrillator_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('defibrillator_id')->constrained('defibrillators')->cascadeOnDelete();
            $table->date('checked_on');
            $table->boolean('passed');
            $table->json('faults')->nullable();
            $table->string('notes', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['defibrillator_id', 'checked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('defibrillator_checks');
        Schema::connection($this->getConnection())->dropIfExists('defibrillators');
    }
};
