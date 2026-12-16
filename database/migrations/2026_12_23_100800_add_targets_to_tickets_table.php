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
     * When a ticket should have its first reply and be resolved by, from the
     * response targets for its priority. Fixed when the ticket is opened or
     * its priority changes, so changing the targets doesn't rewrite history.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->timestamp('respond_by')->nullable()->index();
            $table->timestamp('resolve_by')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->dropIndex(['respond_by']);
            $table->dropIndex(['resolve_by']);
            $table->dropColumn(['respond_by', 'resolve_by']);
        });
    }
};
