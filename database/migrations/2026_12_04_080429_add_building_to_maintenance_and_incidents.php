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
     * Maintenance tasks and incidents can say which building they are in.
     */
    public function up(): void
    {
        foreach (['maintenance_tasks', 'incidents'] as $name) {
            Schema::connection($this->getConnection())->table($name, function (Blueprint $table) {
                $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['maintenance_tasks', 'incidents'] as $name) {
            Schema::connection($this->getConnection())->table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('building_id');
            });
        }
    }
};
