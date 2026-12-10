<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mileage lives with the expense claims, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Business journeys in someone's own vehicle. Each is paid through an
     * expense claim (category mileage) at the HMRC approved rates, and keeps
     * how many of its miles were at the full and the reduced car rate.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('mileage_journeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('expense_claim_id')->unique()->constrained('expense_claims')->cascadeOnDelete();
            $table->date('travelled_on');
            $table->string('from_place', 120);
            $table->string('to_place', 120);
            $table->boolean('is_return')->default(false);
            $table->string('purpose', 150);
            $table->string('vehicle', 20);
            $table->decimal('miles', 7, 1);
            $table->unsignedTinyInteger('passengers')->default(0);
            $table->decimal('full_rate_miles', 7, 1)->default(0);
            $table->decimal('reduced_rate_miles', 7, 1)->default(0);
            $table->timestamps();
            $table->index(['user_id', 'travelled_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('mileage_journeys');
    }
};
