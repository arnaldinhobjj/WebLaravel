<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
     * When an account was turned off (null while it can sign in), and when
     * its owner last signed in.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('users', function (Blueprint $table) {
            $table->timestamp('deactivated_at')->nullable()->index();
            $table->timestamp('last_login_at')->nullable();
        });

        Schema::connection($this->getConnection())->table('leaver_checklists', function (Blueprint $table) {
            $table->timestamp('account_deactivated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('leaver_checklists', function (Blueprint $table) {
            $table->dropColumn('account_deactivated_at');
        });

        Schema::connection($this->getConnection())->table('users', function (Blueprint $table) {
            $table->dropIndex(['deactivated_at']);
            $table->dropColumn(['deactivated_at', 'last_login_at']);
        });
    }
};
