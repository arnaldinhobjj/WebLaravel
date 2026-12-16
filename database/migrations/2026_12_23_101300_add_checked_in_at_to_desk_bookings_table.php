<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Desks live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * When the person arrived at the desk they booked. Bookings nobody checks
     * in to by the release time are freed for others.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('desk_bookings', function (Blueprint $table) {
            $table->timestamp('checked_in_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('desk_bookings', function (Blueprint $table) {
            $table->dropColumn('checked_in_at');
        });
    }
};
