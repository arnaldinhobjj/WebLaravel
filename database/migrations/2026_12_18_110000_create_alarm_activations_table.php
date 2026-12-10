<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Alarm activations live with buildings, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Each time a building's intruder alarm went off: why, who attended,
     * whether the police came and when it was reset.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('alarm_activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->dateTime('activated_at');
            $table->string('zone', 80)->nullable();
            $table->string('cause', 20);
            $table->foreignId('attended_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('attended_at')->nullable();
            $table->boolean('police_called')->default(false);
            $table->string('police_reference', 40)->nullable();
            $table->dateTime('reset_at')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['building_id', 'activated_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('alarm_activations');
    }
};
