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
     * Emails are now kept in lowercase so signing in doesn't depend on how
     * someone typed theirs. An address whose lowercase form another account
     * already uses is left as it is, for someone to sort out by hand.
     */
    public function up(): void
    {
        $users = DB::connection($this->getConnection())->table('users');

        $users->clone()->orderBy('id')->chunkById(200, function ($chunk) use ($users) {
            foreach ($chunk as $user) {
                $lower = mb_strtolower(trim($user->email));
                if ($lower === $user->email || $users->clone()->where('email', $lower)->where('id', '!=', $user->id)->exists()) {
                    continue;
                }

                $users->clone()->where('id', $user->id)->update(['email' => $lower]);
            }
        });
    }

    /**
     * The original capitals aren't kept, so there is nothing to undo.
     */
    public function down(): void
    {
        //
    }
};
