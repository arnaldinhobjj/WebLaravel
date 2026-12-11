<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Service outages live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Systems that are down or struggling: when it started, updates while
     * it is being fixed, and when and why it ended.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('service_outages', function (Blueprint $table) {
            $table->id();
            $table->string('service', 100);
            $table->string('impact', 10);
            $table->string('summary', 300);
            $table->dateTime('started_at');
            $table->dateTime('resolved_at')->nullable();
            $table->string('cause', 1000)->nullable();
            $table->string('status', 10);
            $table->foreignId('reported_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'started_at']);
        });

        Schema::connection($this->getConnection())->create('service_outage_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_outage_id')->constrained('service_outages')->cascadeOnDelete();
            $table->string('body', 1000);
            $table->foreignId('posted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('service_outage_updates');
        Schema::connection($this->getConnection())->dropIfExists('service_outages');
    }
};
