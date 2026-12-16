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
     * The investigation's root-cause analysis: the "5 whys", the fishbone's
     * contributing factors, and the root cause they led to.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('incidents', function (Blueprint $table) {
            $table->json('root_cause_analysis')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('incidents', function (Blueprint $table) {
            $table->dropColumn('root_cause_analysis');
        });
    }
};
