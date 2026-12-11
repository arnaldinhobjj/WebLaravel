<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Customer returns live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Goods a customer sends back: expected, received, inspected and
     * settled with a refund, replacement or repair, and put back into
     * stock when they can be sold again.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('customer_returns', function (Blueprint $table) {
            $table->id();
            $table->string('customer', 120);
            $table->string('order_reference', 60)->nullable();
            $table->string('contact', 150)->nullable();
            $table->string('reason', 12);
            $table->string('item', 200);
            $table->foreignId('stock_item_id')->nullable()->constrained('stock_items')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('details', 1000)->nullable();
            $table->string('status', 10)->default('expected');
            $table->date('received_on')->nullable();
            $table->string('condition', 10)->nullable();
            $table->string('outcome', 12)->nullable();
            $table->unsignedInteger('refund_cents')->nullable();
            $table->foreignId('restocked_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('closing_note', 500)->nullable();
            $table->date('closed_on')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('inspected_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('customer_returns');
    }
};
