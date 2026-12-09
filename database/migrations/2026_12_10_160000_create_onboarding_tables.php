<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Onboarding lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The standard new starter tasks, and a checklist per starter copied from them.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('onboarding_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120)->unique();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('onboarding_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->date('starts_on');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('onboarding_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('onboarding_checklist_id')->constrained('onboarding_checklists')->cascadeOnDelete();
            $table->string('title', 120);
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('done_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('done_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('onboarding_items');
        Schema::connection($this->getConnection())->dropIfExists('onboarding_checklists');
        Schema::connection($this->getConnection())->dropIfExists('onboarding_tasks');
    }
};
