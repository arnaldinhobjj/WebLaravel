<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Users live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Calendar subscription tokens are now stored as a SHA-256 hash. Hashing
     * the ones already made keeps everyone's existing link working.
     */
    public function up(): void
    {
        DB::connection($this->getConnection())->table('users')->whereNotNull('calendar_token')->orderBy('id')
            ->chunkById(200, function ($users) {
                foreach ($users as $user) {
                    if (strlen($user->calendar_token) === 64) {
                        continue;
                    }

                    DB::connection($this->getConnection())->table('users')->where('id', $user->id)
                        ->update(['calendar_token' => hash('sha256', $user->calendar_token)]);
                }
            });
    }

    /**
     * A hash can't be turned back into the link, so links are turned off and
     * people make a new one.
     */
    public function down(): void
    {
        DB::connection($this->getConnection())->table('users')->update(['calendar_token' => null]);
    }
};
