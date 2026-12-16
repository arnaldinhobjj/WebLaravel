<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inspections live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Inspections that come round on a schedule: which checklist, where, who
     * does it, how often, and when it's next due. Inspections started from a
     * schedule point back to it, and finishing one moves the due date on.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('inspection_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_template_id')->constrained('inspection_templates')->cascadeOnDelete();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 160)->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('interval');
            $table->string('unit', 5);
            $table->date('next_due_on');
            $table->timestamps();

            $table->index('next_due_on');
        });

        Schema::connection($this->getConnection())->table('inspections', function (Blueprint $table) {
            $table->foreignId('inspection_schedule_id')->nullable()->constrained('inspection_schedules')->nullOnDelete();
            $table->date('due_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('inspections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inspection_schedule_id');
            $table->dropColumn('due_on');
        });

        Schema::connection($this->getConnection())->dropIfExists('inspection_schedules');
    }
};
