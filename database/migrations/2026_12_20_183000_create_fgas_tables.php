<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F-gas records live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Air conditioning, heat pumps and chillers that hold fluorinated gas,
     * and the leak checks the F-gas regulations ask for.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('fgas_units', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('name', 120);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->string('refrigerant', 20);
            $table->unsignedInteger('gwp');
            $table->decimal('charge_kg', 8, 2);
            $table->boolean('has_leak_detection')->default(false);
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('fgas_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fgas_unit_id')->constrained('fgas_units')->cascadeOnDelete();
            $table->date('checked_on');
            $table->string('engineer', 120);
            $table->boolean('leak_found');
            $table->boolean('repaired')->default(false);
            $table->decimal('refilled_kg', 8, 2)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['fgas_unit_id', 'checked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('fgas_checks');
        Schema::connection($this->getConnection())->dropIfExists('fgas_units');
    }
};
