<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F-gas records live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The refrigerant a unit held, and its GWP, when each check was
     * recorded, so a top-up keeps its emissions if the unit is later
     * converted to another gas. Checks already recorded take the unit's
     * current gas, as nothing else was kept.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('fgas_checks', function (Blueprint $table) {
            $table->string('refrigerant', 20)->nullable()->after('refilled_kg');
            $table->unsignedInteger('gwp')->nullable()->after('refrigerant');
        });

        foreach (DB::connection($this->getConnection())->table('fgas_units')->get(['id', 'refrigerant', 'gwp']) as $unit) {
            DB::connection($this->getConnection())->table('fgas_checks')->where('fgas_unit_id', $unit->id)->update(['refrigerant' => $unit->refrigerant, 'gwp' => $unit->gwp]);
        }
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('fgas_checks', function (Blueprint $table) {
            $table->dropColumn(['refrigerant', 'gwp']);
        });
    }
};
