<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When someone started, for probation and service anniversaries, and
     * who they report to, for appraisals and one-to-ones.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('started_on')->nullable()->after('job_title');
            $table->foreignId('manager_id')->nullable()->after('department_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_id');
            $table->dropColumn('started_on');
        });
    }
};
