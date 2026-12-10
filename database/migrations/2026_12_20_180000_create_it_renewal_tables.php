<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Domains and certificates live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Domain names and certificates that run out, and a log of each renewal.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('it_renewals', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);
            $table->string('name', 150);
            $table->string('provider', 100)->nullable();
            $table->date('expires_on');
            $table->boolean('auto_renews')->default(false);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('used_for', 500)->nullable();
            $table->string('status', 8);
            $table->date('retired_on')->nullable();
            $table->string('retired_reason', 300)->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_on']);
        });

        Schema::connection($this->getConnection())->create('it_renewal_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('it_renewal_id')->constrained('it_renewals')->cascadeOnDelete();
            $table->date('renewed_on');
            $table->date('previous_expires_on');
            $table->date('expires_on');
            $table->string('note', 300)->nullable();
            $table->foreignId('renewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('it_renewal_logs');
        Schema::connection($this->getConnection())->dropIfExists('it_renewals');
    }
};
