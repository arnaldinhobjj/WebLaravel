<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pest control lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Pest contractor visits, and sightings anyone can report, which stay open
     * until they are dealt with.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('pest_visits', function (Blueprint $table) {
            $table->id();
            $table->date('visited_on');
            $table->string('contractor', 120);
            $table->text('findings')->nullable();
            $table->date('next_visit_on')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('visited_on');
        });

        Schema::connection($this->getConnection())->create('pest_sightings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120);
            $table->string('pest', 20);
            $table->string('note', 500)->nullable();
            $table->foreignId('reported_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution', 300)->nullable();
            $table->foreignId('pest_visit_id')->nullable()->constrained('pest_visits')->nullOnDelete();
            $table->timestamps();
            $table->index('resolved_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('pest_sightings');
        Schema::connection($this->getConnection())->dropIfExists('pest_visits');
    }
};
