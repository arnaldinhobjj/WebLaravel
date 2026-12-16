<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Visitors live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * When a visitor agreed to the site rules (or NDA), and which version.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('visitors', function (Blueprint $table) {
            $table->timestamp('agreed_at')->nullable();
            $table->unsignedInteger('agreement_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('visitors', function (Blueprint $table) {
            $table->dropColumn(['agreed_at', 'agreement_version']);
        });
    }
};
