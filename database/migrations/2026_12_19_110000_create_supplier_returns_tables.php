<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Returns live with suppliers and stock, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Goods sent back to a supplier: their return authorisation, what went
     * and how, and the credit that came back.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('delivery_discrepancy_id')->nullable()->constrained('delivery_discrepancies')->nullOnDelete();
            $table->string('reason', 20);
            $table->string('status', 20)->default('requested');
            $table->string('rma_reference', 60)->nullable();
            $table->date('authorised_on')->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('carrier', 80)->nullable();
            $table->string('tracking_number', 80)->nullable();
            $table->date('sent_on')->nullable();
            $table->unsignedInteger('credit_cents')->nullable();
            $table->date('closed_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'supplier_id']);
        });

        Schema::connection($this->getConnection())->create('supplier_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_return_id')->constrained('supplier_returns')->cascadeOnDelete();
            $table->foreignId('stock_item_id')->nullable()->constrained('stock_items')->nullOnDelete();
            $table->string('description', 150);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_cents')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('supplier_return_lines');
        Schema::connection($this->getConnection())->dropIfExists('supplier_returns');
    }
};
