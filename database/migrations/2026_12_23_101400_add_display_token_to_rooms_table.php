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
     * The hash of a room's display-screen link: the screen outside the room
     * shows whether it's free, with no sign-in.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('rooms', function (Blueprint $table) {
            $table->string('display_token', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('rooms', function (Blueprint $table) {
            $table->dropUnique(['display_token']);
            $table->dropColumn('display_token');
        });
    }
};
