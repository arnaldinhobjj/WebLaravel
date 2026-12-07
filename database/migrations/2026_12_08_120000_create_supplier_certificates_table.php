<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supplier certificates live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Insurance and ISO certificates a supplier holds, one of each kind, with when they run out.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('supplier_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('reference', 100)->nullable();
            $table->date('expires_on');
            $table->foreignId('added_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['supplier_id', 'type']);
            $table->index('expires_on');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('supplier_certificates');
    }
};
