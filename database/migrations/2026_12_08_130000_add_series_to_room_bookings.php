<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Room bookings live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Bookings made together as a weekly series share a series id.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('room_bookings', function (Blueprint $table) {
            $table->string('series_id', 36)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('room_bookings', function (Blueprint $table) {
            $table->dropIndex(['series_id']);
            $table->dropColumn('series_id');
        });
    }
};
