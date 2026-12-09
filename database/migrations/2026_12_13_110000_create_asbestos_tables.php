<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The asbestos register lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Known or presumed asbestos-containing materials, where they are, how
     * risky they are, and the inspections that keep an eye on their condition.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('asbestos_items', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('material', 120);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120);
            $table->string('identified', 20)->default('presumed');
            $table->string('condition', 20)->default('good');
            $table->string('risk', 20)->default('low');
            $table->string('action', 160)->nullable();
            $table->unsignedTinyInteger('reinspect_months')->default(12);
            $table->date('removed_on')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('asbestos_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asbestos_item_id')->constrained('asbestos_items')->cascadeOnDelete();
            $table->date('inspected_on');
            $table->string('condition', 20);
            $table->string('inspected_by', 120);
            $table->string('note', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['asbestos_item_id', 'inspected_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('asbestos_inspections');
        Schema::connection($this->getConnection())->dropIfExists('asbestos_items');
    }
};
