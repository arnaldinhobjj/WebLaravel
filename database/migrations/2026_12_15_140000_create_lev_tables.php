<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * LEV lives with the other safety registers, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Local exhaust ventilation: the systems that take dust, fume and
     * vapour away from people, and their COSHH thorough examinations.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('lev_systems', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('name', 120);
            $table->string('controls', 160);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->decimal('design_velocity', 4, 2)->nullable();
            $table->unsignedTinyInteger('exam_months')->default(14);
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('lev_examinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lev_system_id')->constrained('lev_systems')->cascadeOnDelete();
            $table->date('examined_on');
            $table->string('examiner', 120);
            $table->boolean('passed');
            $table->decimal('measured_velocity', 4, 2)->nullable();
            $table->string('findings', 500)->nullable();
            $table->string('report_ref', 40)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['lev_system_id', 'examined_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('lev_examinations');
        Schema::connection($this->getConnection())->dropIfExists('lev_systems');
    }
};
