<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ladders live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Ladders and step-ups, and the detailed inspections that keep them in
     * use: every three or six months, with any defects found.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('ladders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('kind', 20);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->unsignedTinyInteger('inspect_months');
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('ladder_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ladder_id')->constrained('ladders')->cascadeOnDelete();
            $table->date('inspected_on');
            $table->boolean('passed');
            $table->json('faults')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['ladder_id', 'inspected_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('ladder_inspections');
        Schema::connection($this->getConnection())->dropIfExists('ladders');
    }
};
