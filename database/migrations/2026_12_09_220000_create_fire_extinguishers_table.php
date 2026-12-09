<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fire safety records live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The extinguisher register, each serviced once a year.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('fire_extinguishers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('type', 20);
            $table->string('location', 160);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->date('last_serviced_on')->nullable();
            $table->timestamps();

            $table->index('last_serviced_on');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('fire_extinguishers');
    }
};
