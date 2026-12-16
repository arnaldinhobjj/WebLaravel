<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Out of office: between these dates the deputy decides this person's approvals.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('away_from')->nullable();
            $table->date('away_until')->nullable();
            $table->foreignId('deputy_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deputy_id');
            $table->dropColumn(['away_from', 'away_until']);
        });
    }
};
