<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Incidents live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Whether an incident must be reported to the HSE under RIDDOR, under
     * which heading, and when it was reported (with HSE's reference).
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('incidents', function (Blueprint $table) {
            $table->string('riddor_category', 30)->nullable();
            $table->date('riddor_reported_on')->nullable();
            $table->string('riddor_reference', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('incidents', function (Blueprint $table) {
            $table->dropColumn(['riddor_category', 'riddor_reported_on', 'riddor_reference']);
        });
    }
};
