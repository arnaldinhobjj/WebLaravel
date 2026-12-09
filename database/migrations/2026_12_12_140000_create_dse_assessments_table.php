<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * DSE assessments live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Display screen equipment self-assessments: each person answers a short
     * workstation checklist once a year, and anything they flag is reviewed.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('dse_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('completed_on');
            $table->json('issues');
            $table->unsignedTinyInteger('issue_count')->default(0);
            $table->string('comments', 1000)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'completed_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('dse_assessments');
    }
};
