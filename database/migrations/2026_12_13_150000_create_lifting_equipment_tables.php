<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lifting equipment lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Lifting equipment (forklifts, hoists, slings, lifts) with its safe
     * working load, and the thorough examinations LOLER asks for every 6 or
     * 12 months, with any defects found.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('lifting_equipment', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('name', 120);
            $table->string('kind', 20);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->unsignedInteger('swl_kg');
            $table->boolean('lifts_people')->default(false);
            $table->unsignedTinyInteger('exam_months')->default(12);
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('lifting_examinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lifting_equipment_id')->constrained('lifting_equipment')->cascadeOnDelete();
            $table->date('examined_on');
            $table->string('examiner', 120);
            $table->string('result', 20);
            $table->string('defects', 500)->nullable();
            $table->date('fix_by')->nullable();
            $table->string('report_ref', 40)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['lifting_equipment_id', 'examined_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('lifting_examinations');
        Schema::connection($this->getConnection())->dropIfExists('lifting_equipment');
    }
};
