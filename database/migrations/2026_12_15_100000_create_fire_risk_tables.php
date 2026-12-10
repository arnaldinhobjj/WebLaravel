<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fire risk assessments live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * A fire risk assessment of each building, reviewed on a schedule, and
     * the actions each one found.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('fire_risk_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->date('assessed_on');
            $table->string('assessor', 120);
            $table->string('risk_level', 20);
            $table->unsignedTinyInteger('review_months');
            $table->string('summary', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['building_id', 'assessed_on']);
        });

        Schema::connection($this->getConnection())->create('fire_risk_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fire_risk_assessment_id')->constrained('fire_risk_assessments')->cascadeOnDelete();
            $table->string('description', 300);
            $table->string('priority', 10);
            $table->date('due_on');
            $table->date('done_on')->nullable();
            $table->foreignId('done_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 300)->nullable();
            $table->timestamps();
            $table->index(['done_on', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('fire_risk_actions');
        Schema::connection($this->getConnection())->dropIfExists('fire_risk_assessments');
    }
};
