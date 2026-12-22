<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rooms live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Whether the screen outside the room shows just "Booked" instead of
     * booking titles, for rooms where titles shouldn't be read by passers-by.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('rooms', function (Blueprint $table) {
            $table->boolean('display_hides_titles')->default(false);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('rooms', function (Blueprint $table) {
            $table->dropColumn('display_hides_titles');
        });
    }
};
