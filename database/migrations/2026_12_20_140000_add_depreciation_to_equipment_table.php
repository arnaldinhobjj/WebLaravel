<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Equipment lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * What depreciation needs beyond the cost and purchase date: a useful
     * life when it differs from the category's, what it will still be worth
     * at the end of that life, and when it left the books and for how much.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('equipment', function (Blueprint $table) {
            $table->unsignedSmallInteger('useful_life_years')->nullable();
            $table->unsignedBigInteger('residual_cents')->nullable();
            $table->date('disposed_on')->nullable();
            $table->unsignedBigInteger('disposal_cents')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('equipment', function (Blueprint $table) {
            $table->dropColumn(['useful_life_years', 'residual_cents', 'disposed_on', 'disposal_cents']);
        });
    }
};
