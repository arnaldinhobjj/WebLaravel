<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Data breaches live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Personal data breaches: reported by anyone, assessed for risk,
     * reported to the regulator within 72 hours when they risk people's
     * rights, and closed with what was learnt.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('data_breaches', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->timestamp('discovered_at');
            $table->string('description', 2000);
            $table->string('data_affected', 1000)->nullable();
            $table->unsignedInteger('people_affected')->nullable();
            $table->string('risk', 10)->nullable();
            $table->string('risk_reason', 500)->nullable();
            $table->timestamp('contained_at')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->string('regulator_reference', 60)->nullable();
            $table->string('late_reason', 500)->nullable();
            $table->date('people_told_on')->nullable();
            $table->string('status', 10);
            $table->date('closed_on')->nullable();
            $table->string('lessons', 1000)->nullable();
            $table->foreignId('reported_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('handled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'discovered_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('data_breaches');
    }
};
