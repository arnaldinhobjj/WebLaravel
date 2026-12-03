<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tickets live on their own connection (Oracle by default), see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    /**
     * The ticket a ticket was closed as a duplicate of.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->foreignId('duplicate_of_id')->nullable()->constrained('tickets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicate_of_id');
        });
    }
};
