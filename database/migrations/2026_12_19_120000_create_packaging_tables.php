<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Packaging lives with stock and suppliers, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Returnable packaging (pallets, roll cages, crates, IBCs) coming in
     * with deliveries and going back out, so the balance held with each
     * supplier or haulier is known.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('packaging_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedInteger('deposit_cents')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('packaging_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('packaging_type_id')->constrained('packaging_types')->cascadeOnDelete();
            $table->string('counterparty', 120);
            $table->string('direction', 3);
            $table->unsignedInteger('quantity');
            $table->date('moved_on');
            $table->string('reference', 60)->nullable();
            $table->string('notes', 300)->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['counterparty', 'packaging_type_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('packaging_movements');
        Schema::connection($this->getConnection())->dropIfExists('packaging_types');
    }
};
