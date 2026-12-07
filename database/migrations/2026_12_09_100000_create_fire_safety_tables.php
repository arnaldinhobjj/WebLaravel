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
     * Fire alarm call points and their weekly tests, and fire drills.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('fire_call_points', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('location', 160);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('fire_alarm_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fire_call_point_id')->constrained('fire_call_points')->cascadeOnDelete();
            $table->timestamp('tested_at');
            $table->boolean('passed');
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['fire_call_point_id', 'tested_at']);
            $table->index('tested_at');
        });

        Schema::connection($this->getConnection())->create('fire_drills', function (Blueprint $table) {
            $table->id();
            $table->timestamp('held_at');
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->unsignedInteger('evacuation_seconds');
            $table->unsignedInteger('people_count')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('held_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('fire_drills');
        Schema::connection($this->getConnection())->dropIfExists('fire_alarm_tests');
        Schema::connection($this->getConnection())->dropIfExists('fire_call_points');
    }
};
