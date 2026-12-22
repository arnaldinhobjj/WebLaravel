<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Maintenance lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * When the task was due at the time it was done, so the Trends by month
     * widget can count maintenance done late.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('maintenance_logs', function (Blueprint $table) {
            $table->date('due_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('maintenance_logs', function (Blueprint $table) {
            $table->dropColumn('due_on');
        });
    }
};
