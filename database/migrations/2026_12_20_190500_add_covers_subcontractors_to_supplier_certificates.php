<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supplier certificates live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Whether a supplier's insurance also covers the subcontractors it
     * brings on site, which the supplier pays extra for.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('supplier_certificates', function (Blueprint $table) {
            $table->boolean('covers_subcontractors')->default(false)->after('expires_on');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('supplier_certificates', function (Blueprint $table) {
            $table->dropColumn('covers_subcontractors');
        });
    }
};
