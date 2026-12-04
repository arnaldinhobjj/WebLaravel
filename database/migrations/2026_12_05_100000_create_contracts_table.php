<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contracts live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Agreements with suppliers: when they run, how much notice ending one
     * takes, and whether they roll over by themselves.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('reference', 60)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('notice_days')->default(30);
            $table->boolean('auto_renews')->default(false);
            $table->unsignedSmallInteger('renewal_months')->default(12);
            $table->unsignedBigInteger('annual_value_cents')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('ends_on');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('contracts');
    }
};
