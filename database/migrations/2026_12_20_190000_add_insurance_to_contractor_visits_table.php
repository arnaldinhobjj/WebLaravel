<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contractor visits live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * How the firm's public liability insurance was checked at sign in:
     * on record for the supplier until a date, or seen on arrival.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('contractor_visits', function (Blueprint $table) {
            $table->date('insured_until')->nullable()->after('inducted');
            $table->boolean('insurance_seen')->default(false)->after('insured_until');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('contractor_visits', function (Blueprint $table) {
            $table->dropColumn(['insured_until', 'insurance_seen']);
        });
    }
};
