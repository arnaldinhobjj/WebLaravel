<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The water log lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Water outlets (taps and showers) and their flushes and temperature checks.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('water_outlets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('supply', 10);
            $table->boolean('little_used')->default(false);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('water_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('water_outlet_id')->constrained('water_outlets')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->decimal('temperature', 4, 1)->nullable();
            $table->dateTime('checked_at');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->index(['water_outlet_id', 'kind', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('water_checks');
        Schema::connection($this->getConnection())->dropIfExists('water_outlets');
    }
};
