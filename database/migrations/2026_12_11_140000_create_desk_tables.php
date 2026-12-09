<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Desks live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Hot desks and who has booked each one on which day.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('desks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('area', 60)->nullable();
            $table->string('features', 120)->nullable();
            $table->boolean('out_of_use')->default(false);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('desk_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('desk_id')->constrained('desks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('booked_on');
            $table->timestamps();

            $table->unique(['desk_id', 'booked_on']);
            $table->unique(['user_id', 'booked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('desk_bookings');
        Schema::connection($this->getConnection())->dropIfExists('desks');
    }
};
