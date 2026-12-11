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
     * Only one outage can be open per service: open_key is the service name
     * in lower case while it's open and cleared when it's closed, and the
     * unique index stops two people reporting it at the same moment from
     * opening it twice. Of any already open twice, the first keeps the key.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('service_outages', function (Blueprint $table) {
            $table->string('open_key', 100)->nullable()->unique()->after('service');
        });

        $keyed = [];
        foreach (DB::connection($this->getConnection())->table('service_outages')->where('status', 'open')->orderBy('started_at')->orderBy('id')->get(['id', 'service']) as $outage) {
            $key = mb_strtolower(trim($outage->service));
            if (! isset($keyed[$key])) {
                $keyed[$key] = true;
                DB::connection($this->getConnection())->table('service_outages')->where('id', $outage->id)->update(['open_key' => $key]);
            }
        }
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('service_outages', function (Blueprint $table) {
            $table->dropUnique(['open_key']);
            $table->dropColumn('open_key');
        });
    }
};
