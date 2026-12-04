<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invoices live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Supplier invoices, matched to purchase orders, approved and paid.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->string('number', 60);
            $table->date('issued_on');
            $table->date('due_on');
            $table->unsignedBigInteger('amount_cents');
            $table->string('status', 20)->default('received');
            $table->foreignId('logged_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('payment_reference', 60)->nullable();
            $table->text('dispute_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['supplier_id', 'number']);
            $table->index(['status', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('invoices');
    }
};
