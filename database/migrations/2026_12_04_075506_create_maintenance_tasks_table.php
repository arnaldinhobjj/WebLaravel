<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Maintenance lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Recurring (preventive) maintenance: what to do, where, how often and when next.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('maintenance_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('asset', 120)->nullable();
            $table->unsignedSmallInteger('every_days');
            $table->date('next_due_on')->index();
            $table->date('last_done_on')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('instructions')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('maintenance_tasks');
    }
};
