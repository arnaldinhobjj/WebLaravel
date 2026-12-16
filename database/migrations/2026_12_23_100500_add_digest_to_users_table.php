<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * An emailed summary of the bell: off, daily or weekly, and when the last one went.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('users', function (Blueprint $table) {
            $table->string('digest_frequency', 10)->default('off');
            $table->timestamp('digest_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('users', function (Blueprint $table) {
            $table->dropColumn(['digest_frequency', 'digest_sent_at']);
        });
    }
};
