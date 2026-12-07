<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stocktakes live with the stock data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * A count of everything in one warehouse: what the system expected when
     * the count started, and what was found.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('stocktakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->string('status', 12)->default('open');
            $table->foreignId('started_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('finished_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'status']);
        });

        Schema::connection($this->getConnection())->create('stocktake_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stocktake_id')->constrained('stocktakes')->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->integer('expected');
            $table->integer('counted')->nullable();

            $table->unique(['stocktake_id', 'stock_item_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('stocktake_lines');
        Schema::connection($this->getConnection())->dropIfExists('stocktakes');
    }
};
