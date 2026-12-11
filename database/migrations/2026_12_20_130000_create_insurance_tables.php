<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Insurance lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Insurance policies with their renewal dates and premiums, and the
     * claims made on them through to settlement.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('insurance_policies', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);
            $table->string('insurer', 120);
            $table->string('broker', 120)->nullable();
            $table->string('policy_number', 60);
            $table->string('cover', 500)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedInteger('premium_cents');
            $table->unsignedInteger('excess_cents')->nullable();
            $table->unsignedBigInteger('sum_insured_cents')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('ends_on');
        });

        Schema::connection($this->getConnection())->create('insurance_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insurance_policy_id')->constrained('insurance_policies')->cascadeOnDelete();
            $table->date('incident_on');
            $table->string('description', 1000);
            $table->unsignedInteger('estimate_cents')->nullable();
            $table->string('status', 10)->default('open');
            $table->string('claim_reference', 60)->nullable();
            $table->date('submitted_on')->nullable();
            $table->unsignedInteger('settled_cents')->nullable();
            $table->date('closed_on')->nullable();
            $table->string('outcome_note', 500)->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'incident_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('insurance_claims');
        Schema::connection($this->getConnection())->dropIfExists('insurance_policies');
    }
};
