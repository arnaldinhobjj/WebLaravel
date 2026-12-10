<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Backups live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * What gets backed up, where to and how often, and each check that the
     * backups ran or that a restore works.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('backup_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('covers', 300);
            $table->string('destination', 150);
            $table->string('frequency', 8);
            $table->boolean('offsite')->default(false);
            $table->unsignedTinyInteger('restore_test_every_months')->default(3);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 8);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('backup_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_job_id')->constrained('backup_jobs')->cascadeOnDelete();
            $table->date('checked_on');
            $table->string('kind', 8);
            $table->string('result', 8);
            $table->unsignedSmallInteger('restore_minutes')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('checked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['backup_job_id', 'kind', 'checked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('backup_checks');
        Schema::connection($this->getConnection())->dropIfExists('backup_jobs');
    }
};
