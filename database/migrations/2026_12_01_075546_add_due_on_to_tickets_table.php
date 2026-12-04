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
     * The day a ticket should be done by, for overdue badges and the "Due" filter.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->date('due_on')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->dropIndex(['due_on']);
            $table->dropColumn('due_on');
        });
    }
};
