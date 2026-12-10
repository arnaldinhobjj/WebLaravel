<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Outages live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The impact an outage started with, and the impact each update set,
     * so the time down and the time struggling are counted separately when
     * it changes. Outages logged before this keep their current impact for
     * their whole length, as nothing else was recorded.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('service_outages', function (Blueprint $table) {
            $table->string('initial_impact', 20)->nullable()->after('impact');
        });
        Schema::connection($this->getConnection())->table('service_outage_updates', function (Blueprint $table) {
            $table->string('impact', 20)->nullable()->after('body');
        });

        DB::connection($this->getConnection())->table('service_outages')->update(['initial_impact' => DB::raw('impact')]);
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('service_outage_updates', function (Blueprint $table) {
            $table->dropColumn('impact');
        });
        Schema::connection($this->getConnection())->table('service_outages', function (Blueprint $table) {
            $table->dropColumn('initial_impact');
        });
    }
};
