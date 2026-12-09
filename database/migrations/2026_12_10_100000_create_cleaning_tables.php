<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cleaning records live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Areas on the cleaning schedule and each time one was cleaned.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('cleaning_areas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('frequency', 10);
            $table->string('instructions', 500)->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('cleaning_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cleaning_area_id')->constrained('cleaning_areas')->cascadeOnDelete();
            $table->timestamp('cleaned_at');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->index(['cleaning_area_id', 'cleaned_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('cleaning_logs');
        Schema::connection($this->getConnection())->dropIfExists('cleaning_areas');
    }
};
