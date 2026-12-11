<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The legal register lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The laws and regulations that apply, how they apply, and each
     * evaluation of whether we comply.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('legal_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('area', 20);
            $table->string('applies_how', 1000);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('evaluate_every_months')->default(12);
            $table->timestamps();
            $table->index('area');
        });

        Schema::connection($this->getConnection())->create('legal_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_requirement_id')->constrained('legal_requirements')->cascadeOnDelete();
            $table->date('evaluated_on');
            $table->string('result', 10);
            $table->string('note', 1000)->nullable();
            $table->foreignId('evaluated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['legal_requirement_id', 'evaluated_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('legal_evaluations');
        Schema::connection($this->getConnection())->dropIfExists('legal_requirements');
    }
};
