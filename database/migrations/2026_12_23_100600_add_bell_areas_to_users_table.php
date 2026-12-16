<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per area of the menu: bell only (the default), bell and email, or off.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('bell_areas')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('bell_areas');
        });
    }
};
