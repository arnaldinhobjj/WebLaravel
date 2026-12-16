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
     * QR posters for reporting a near miss or hazard without signing in. The
     * link's secret is kept encrypted (so the poster can be printed again)
     * and as a hash (to find the poster from a scan).
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('incident_report_points', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->text('token');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('incident_report_points');
    }
};
