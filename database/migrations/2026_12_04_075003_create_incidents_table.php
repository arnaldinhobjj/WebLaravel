<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Incidents live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Safety, security and environmental incidents and near misses.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('incidents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('type', 30)->index();
            $table->string('severity', 20)->index();
            $table->string('status', 20)->default('open')->index();
            $table->string('location', 120)->nullable();
            $table->dateTime('occurred_at')->index();
            $table->text('description');
            $table->text('outcome')->nullable();
            $table->foreignId('reported_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('incidents');
    }
};
