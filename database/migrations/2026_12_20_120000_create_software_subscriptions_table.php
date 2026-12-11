<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Subscriptions live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Software paid for by the month or year: what it costs, how many
     * licences are used, who looks after it and when it renews.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('software_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('vendor', 120)->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 12);
            $table->string('billing', 8);
            $table->unsignedInteger('cost_cents');
            $table->unsignedInteger('seats_total')->nullable();
            $table->unsignedInteger('seats_used')->nullable();
            $table->date('renews_on');
            $table->boolean('auto_renews')->default(true);
            $table->unsignedSmallInteger('notice_days')->default(30);
            $table->string('status', 10)->default('active');
            $table->date('cancelled_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->index(['status', 'renews_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('software_subscriptions');
    }
};
