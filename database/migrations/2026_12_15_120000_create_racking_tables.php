<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Racking lives with the warehouses, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Pallet racking runs, their monthly in-house and yearly expert
     * inspections, and damage reported as red, amber or green.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('racking_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('reference', 20)->unique();
            $table->string('description', 120)->nullable();
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('racking_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('racking_run_id')->constrained('racking_runs')->cascadeOnDelete();
            $table->date('inspected_on');
            $table->string('kind', 10);
            $table->string('inspector', 120);
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['racking_run_id', 'kind', 'inspected_on']);
        });

        Schema::connection($this->getConnection())->create('racking_damages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('racking_run_id')->constrained('racking_runs')->cascadeOnDelete();
            $table->date('found_on');
            $table->string('position', 60);
            $table->string('severity', 10);
            $table->string('description', 300);
            $table->foreignId('reported_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('repaired_on')->nullable();
            $table->string('repair_note', 300)->nullable();
            $table->foreignId('repaired_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['racking_run_id', 'repaired_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('racking_damages');
        Schema::connection($this->getConnection())->dropIfExists('racking_inspections');
        Schema::connection($this->getConnection())->dropIfExists('racking_runs');
    }
};
