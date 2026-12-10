<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Internal audits live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The internal audit programme and what each audit found, followed to
     * closure.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('audits', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('standard', 100)->nullable();
            $table->string('scope', 1000)->nullable();
            $table->foreignId('lead_auditor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('planned_on');
            $table->date('done_on')->nullable();
            $table->string('summary', 2000)->nullable();
            $table->string('status', 10);
            $table->timestamps();
            $table->index(['status', 'planned_on']);
        });

        Schema::connection($this->getConnection())->create('audit_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_id')->constrained('audits')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('description', 1000);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->date('closed_on')->nullable();
            $table->string('closure_note', 500)->nullable();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['closed_on', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('audit_findings');
        Schema::connection($this->getConnection())->dropIfExists('audits');
    }
};
