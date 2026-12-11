<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Purchase requests live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Something someone needs bought: purchasing turn it into a draft
     * purchase order or decline it, and the person who asked is told.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('item', 200);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('estimate_cents')->nullable();
            $table->date('needed_by')->nullable();
            $table->string('reason', 500);
            $table->string('link', 500)->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('status', 10)->default('pending');
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['requested_by_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('purchase_requests');
    }
};
