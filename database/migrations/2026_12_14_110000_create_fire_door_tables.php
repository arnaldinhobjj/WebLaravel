<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fire doors live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Fire doors and their inspections against the standard checklist:
     * every six months, or every three for doors that see heavy use.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('fire_doors', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120);
            $table->string('rating', 10);
            $table->unsignedTinyInteger('inspect_months');
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('fire_door_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fire_door_id')->constrained('fire_doors')->cascadeOnDelete();
            $table->date('inspected_on');
            $table->boolean('passed');
            $table->json('faults')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['fire_door_id', 'inspected_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('fire_door_inspections');
        Schema::connection($this->getConnection())->dropIfExists('fire_doors');
    }
};
