<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Complaints live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Complaints from customers and the public: acknowledged within two
     * working days, answered within twenty, and reopened if the
     * complainant isn't satisfied.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('complaints', function (Blueprint $table) {
            $table->id();
            $table->string('complainant', 150);
            $table->string('contact', 150)->nullable();
            $table->date('received_on');
            $table->string('channel', 12);
            $table->string('category', 12);
            $table->string('summary', 150);
            $table->string('details', 3000);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('acknowledged_on')->nullable();
            $table->string('status', 10);
            $table->date('escalated_on')->nullable();
            $table->string('escalation_note', 1000)->nullable();
            $table->string('outcome', 12)->nullable();
            $table->string('response', 3000)->nullable();
            $table->unsignedInteger('remedy_cents')->nullable();
            $table->date('resolved_on')->nullable();
            $table->foreignId('logged_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'received_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('complaints');
    }
};
