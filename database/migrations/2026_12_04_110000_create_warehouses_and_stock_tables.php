<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stock lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Warehouses, the items kept in them, how many of each are where, and
     * every movement that changed that.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('code', 12)->unique();
            $table->string('location', 200)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        $schema->create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 40)->unique();
            $table->string('name', 120)->index();
            $table->string('unit', 20)->default('each');
            $table->unsignedInteger('min_level')->default(0);
            $table->unsignedInteger('reorder_quantity')->default(0);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->unsignedBigInteger('unit_price_cents')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $schema->create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->integer('quantity')->default(0);
            $table->timestamps();
            $table->unique(['stock_item_id', 'warehouse_id']);
        });

        $schema->create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('to_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->integer('change');
            $table->string('reason', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['stock_item_id', 'id']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('stock_movements');
        $schema->dropIfExists('stock_levels');
        $schema->dropIfExists('stock_items');
        $schema->dropIfExists('warehouses');
    }
};
