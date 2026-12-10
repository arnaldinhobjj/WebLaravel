<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Safety roles live with people and their training, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Safety roles such as first aider and fire marshal: who holds each
     * in which building, and how many each building needs.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('safety_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->foreignId('training_course_id')->nullable()->constrained('training_courses')->nullOnDelete();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('safety_role_holders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('safety_role_id')->constrained('safety_roles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['safety_role_id', 'user_id', 'building_id']);
        });

        Schema::connection($this->getConnection())->create('safety_role_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('safety_role_id')->constrained('safety_roles')->cascadeOnDelete();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->unsignedTinyInteger('needed');
            $table->timestamps();
            $table->unique(['safety_role_id', 'building_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('safety_role_targets');
        Schema::connection($this->getConnection())->dropIfExists('safety_role_holders');
        Schema::connection($this->getConnection())->dropIfExists('safety_roles');
    }
};
