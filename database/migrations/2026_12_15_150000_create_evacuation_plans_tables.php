<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plans belong with the people they are for, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Personal emergency evacuation plans (PEEPs): how someone who needs
     * help gets out in an emergency, and the buddies who help them.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('evacuation_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->json('needs');
            $table->date('temporary_until')->nullable();
            $table->string('alert', 300)->nullable();
            $table->string('route', 500);
            $table->string('equipment', 120)->nullable();
            $table->date('reviewed_on');
            $table->timestamp('agreed_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('evacuation_plan_buddies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evacuation_plan_id')->constrained('evacuation_plans')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unique(['evacuation_plan_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('evacuation_plan_buddies');
        Schema::connection($this->getConnection())->dropIfExists('evacuation_plans');
    }
};
