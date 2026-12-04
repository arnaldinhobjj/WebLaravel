<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Visitors live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The visitor log: who is expected, who is on site and who has left.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('visitors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('company')->nullable();
            $table->foreignId('host_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('purpose', 500)->nullable();
            $table->string('badge', 50)->nullable();
            $table->dateTime('expected_at')->nullable()->index();
            $table->dateTime('arrived_at')->nullable()->index();
            $table->dateTime('left_at')->nullable();
            $table->foreignId('registered_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('visitors');
    }
};
