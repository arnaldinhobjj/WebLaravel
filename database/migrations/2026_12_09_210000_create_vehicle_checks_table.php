<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fleet data lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Walkaround checks drivers do before using a vehicle: each item OK or a
     * defect, and whether the vehicle is safe to drive.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('vehicle_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at');
            $table->json('defects');
            $table->string('note', 500)->nullable();
            $table->boolean('safe_to_drive');
            $table->timestamps();

            $table->index(['vehicle_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('vehicle_checks');
    }
};
