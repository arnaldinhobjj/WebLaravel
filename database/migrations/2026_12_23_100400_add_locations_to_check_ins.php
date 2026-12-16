<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Where the phone was at each lone working check-in and patrol checkpoint,
     * when it shared its position.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('lone_work_sessions', function (Blueprint $table) {
            $table->decimal('check_in_latitude', 9, 6)->nullable();
            $table->decimal('check_in_longitude', 9, 6)->nullable();
            $table->unsignedInteger('check_in_accuracy_metres')->nullable();
        });
        Schema::connection($this->getConnection())->table('patrol_checks', function (Blueprint $table) {
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->unsignedInteger('accuracy_metres')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('patrol_checks', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'accuracy_metres']);
        });
        Schema::connection($this->getConnection())->table('lone_work_sessions', function (Blueprint $table) {
            $table->dropColumn(['check_in_latitude', 'check_in_longitude', 'check_in_accuracy_metres']);
        });
    }
};
