<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Corrective actions live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Follow-up work raised from an incident or a risk, owned by someone and due by a date.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('corrective_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->nullable()->constrained('incidents')->cascadeOnDelete();
            $table->foreignId('risk_id')->nullable()->constrained('risks')->cascadeOnDelete();
            $table->string('title', 200);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('done_note', 300)->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'done_at']);
            $table->index(['done_at', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('corrective_actions');
    }
};
