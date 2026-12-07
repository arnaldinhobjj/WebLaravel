<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permits live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Permits to work: dangerous work that someone else approves before it starts
     * and that is closed out when the area is safe again.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('work_permits', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('title', 160);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120);
            $table->string('done_by', 120);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->text('checks');
            $table->text('extra_precautions')->nullable();
            $table->string('status', 12)->default('requested');
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_note', 300)->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('work_permits');
    }
};
