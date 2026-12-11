<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Access reviews live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The access an account has once IT has made a change, so the next
     * review starts from it rather than from what the account had before.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('access_review_entries', function (Blueprint $table) {
            $table->string('access_after', 100)->nullable()->after('access');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('access_review_entries', function (Blueprint $table) {
            $table->dropColumn('access_after');
        });
    }
};
