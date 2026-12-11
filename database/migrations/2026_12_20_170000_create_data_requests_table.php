<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Data requests live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Requests from people about the data held on them (a copy, a
     * correction, erasure and so on), answered within a month of
     * receiving them or of proof of identity.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('data_requests', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 15);
            $table->string('requester_name', 150);
            $table->string('requester_contact', 150)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('received_on');
            $table->string('details', 2000);
            $table->date('identity_requested_on')->nullable();
            $table->date('identity_verified_on')->nullable();
            $table->date('extended_on')->nullable();
            $table->string('extension_reason', 500)->nullable();
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10);
            $table->date('closed_on')->nullable();
            $table->string('outcome', 1000)->nullable();
            $table->foreignId('logged_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'received_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('data_requests');
    }
};
