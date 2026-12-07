<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Purchase orders and stock live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * A line can be for a stock item and counts what has arrived of it. Stock
     * that came in with an order points at it.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('purchase_order_lines', function (Blueprint $table) {
            $table->foreignId('stock_item_id')->nullable()->after('purchase_order_id')->constrained('stock_items')->nullOnDelete();
            $table->unsignedInteger('received_quantity')->default(0)->after('quantity');
        });

        Schema::connection($this->getConnection())->table('stock_movements', function (Blueprint $table) {
            $table->foreignId('purchase_order_id')->nullable()->after('work_order_id')->constrained('purchase_orders')->nullOnDelete();
        });

        // Orders received before this counted everything as arrived.
        DB::connection($this->getConnection())->table('purchase_order_lines')
            ->whereIn('purchase_order_id', DB::connection($this->getConnection())->table('purchase_orders')->where('status', 'received')->select('id'))
            ->update(['received_quantity' => DB::raw('quantity')]);
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_order_id');
        });

        Schema::connection($this->getConnection())->table('purchase_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_item_id');
            $table->dropColumn('received_quantity');
        });
    }
};
