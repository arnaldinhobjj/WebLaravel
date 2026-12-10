<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pressure systems live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Compressors, boilers, autoclaves and other pressure systems, their
     * written schemes of examination, and the examinations themselves.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('pressure_systems', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('name', 120);
            $table->string('kind', 20);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->decimal('safe_limit_bar', 7, 2)->nullable();
            $table->string('scheme_ref', 40)->nullable();
            $table->string('scheme_by', 120)->nullable();
            $table->date('scheme_on')->nullable();
            $table->unsignedTinyInteger('exam_months');
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('pressure_examinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pressure_system_id')->constrained('pressure_systems')->cascadeOnDelete();
            $table->date('examined_on');
            $table->string('examiner', 120);
            $table->string('result', 10);
            $table->date('repairs_by')->nullable();
            $table->date('repairs_done_on')->nullable();
            $table->string('findings', 500)->nullable();
            $table->string('report_ref', 40)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pressure_system_id', 'examined_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('pressure_examinations');
        Schema::connection($this->getConnection())->dropIfExists('pressure_systems');
    }
};
