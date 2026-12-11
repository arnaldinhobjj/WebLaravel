<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Forklifts live with the warehouses, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Forklifts and other powered trucks, the pre-use check before each
     * day's use, and the operators licensed to drive them.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('forklifts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('kind', 20);
            $table->string('make_model', 80)->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->date('retired_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('forklift_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('forklift_id')->constrained('forklifts')->cascadeOnDelete();
            $table->date('checked_on');
            $table->unsignedInteger('hours')->nullable();
            $table->boolean('passed');
            $table->json('faults')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['forklift_id', 'checked_on']);
        });

        Schema::connection($this->getConnection())->create('forklift_operators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->json('kinds');
            $table->string('certificate', 60)->nullable();
            $table->date('trained_on');
            $table->date('expires_on');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('forklift_operators');
        Schema::connection($this->getConnection())->dropIfExists('forklift_checks');
        Schema::connection($this->getConnection())->dropIfExists('forklifts');
    }
};
