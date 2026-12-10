<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stock lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Batches of a stock item in a warehouse, with their lot number and
     * expiry date. quantity is what's left of the batch; stock going out
     * uses the batches that expire first.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->string('lot_number', 60);
            $table->date('expires_on');
            $table->unsignedInteger('quantity');
            $table->date('received_on');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['stock_item_id', 'warehouse_id', 'expires_on']);
            $table->index(['expires_on', 'quantity']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('stock_batches');
    }
};
