<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Equipment lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * How often equipment is calibrated, and each calibration with its
     * certificate and when the next one is due.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('equipment', function (Blueprint $table) {
            $table->unsignedTinyInteger('calibration_every_months')->nullable()->after('warranty_ends_on');
        });

        Schema::connection($this->getConnection())->create('equipment_calibrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->date('calibrated_on');
            $table->date('next_due_on');
            $table->boolean('passed')->default(true);
            $table->string('certificate_number', 60)->nullable();
            $table->string('calibrated_by', 120)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['equipment_id', 'next_due_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('equipment_calibrations');
        Schema::connection($this->getConnection())->table('equipment', function (Blueprint $table) {
            $table->dropColumn('calibration_every_months');
        });
    }
};
