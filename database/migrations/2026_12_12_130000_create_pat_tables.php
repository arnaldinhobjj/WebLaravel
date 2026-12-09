<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PAT testing lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Portable electrical appliances and their PAT tests: each appliance is
     * retested every so many months, and one that fails comes out of use.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('pat_appliances', function (Blueprint $table) {
            $table->id();
            $table->string('asset_code', 20)->unique();
            $table->string('description', 120);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->unsignedTinyInteger('retest_months')->default(12);
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('pat_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pat_appliance_id')->constrained('pat_appliances')->cascadeOnDelete();
            $table->date('tested_on');
            $table->boolean('passed');
            $table->string('tested_by', 120);
            $table->string('note', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pat_appliance_id', 'tested_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('pat_tests');
        Schema::connection($this->getConnection())->dropIfExists('pat_appliances');
    }
};
