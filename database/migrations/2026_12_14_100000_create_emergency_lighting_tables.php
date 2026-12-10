<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Emergency lighting lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Emergency lights (or the circuits that feed them) and the tests
     * BS 5266 asks for: a short functional test every month and a full
     * rated-duration test every year.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('emergency_lights', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120);
            $table->string('kind', 20);
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('emergency_light_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('emergency_light_id')->constrained('emergency_lights')->cascadeOnDelete();
            $table->date('tested_on');
            $table->string('kind', 10);
            $table->string('result', 10);
            $table->string('notes', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['emergency_light_id', 'tested_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('emergency_light_tests');
        Schema::connection($this->getConnection())->dropIfExists('emergency_lights');
    }
};
