<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Discrepancies live with suppliers and orders, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Deliveries that arrived short, over, damaged or wrong: what was
     * expected and received, what it's worth, and how the supplier put it
     * right.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('delivery_discrepancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->date('received_on');
            $table->string('kind', 20);
            $table->string('item', 150);
            $table->unsignedInteger('quantity_expected')->nullable();
            $table->unsignedInteger('quantity_received')->nullable();
            $table->unsignedInteger('value_cents')->nullable();
            $table->string('details', 1000)->nullable();
            $table->string('status', 20)->default('open');
            $table->date('raised_on')->nullable();
            $table->string('supplier_reference', 60)->nullable();
            $table->string('outcome', 20)->nullable();
            $table->unsignedInteger('credit_cents')->nullable();
            $table->date('resolved_on')->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'received_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('delivery_discrepancies');
    }
};
