<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Health surveillance lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Who needs which health surveillance (hearing, skin, lungs and so on),
     * and each check: the outcome and when the next one is due.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('health_surveillance_enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('reason', 200)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'kind']);
        });

        Schema::connection($this->getConnection())->create('health_surveillance_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->date('checked_on');
            $table->string('outcome', 20);
            $table->date('next_due_on');
            $table->string('provider', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'kind', 'checked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('health_surveillance_checks');
        Schema::connection($this->getConnection())->dropIfExists('health_surveillance_enrolments');
    }
};
