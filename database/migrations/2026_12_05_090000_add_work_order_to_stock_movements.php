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
     * Parts taken out for (or returned from) a work order point at it.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('stock_movements', function (Blueprint $table) {
            $table->foreignId('work_order_id')->nullable()->after('to_warehouse_id')->constrained('work_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_order_id');
        });
    }
};
