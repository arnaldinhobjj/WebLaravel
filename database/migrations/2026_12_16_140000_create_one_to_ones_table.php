<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One-to-ones live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * One-to-ones and yearly appraisals between a manager and someone who
     * reports to them, with notes from both sides.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('one_to_ones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 12);
            $table->date('held_on');
            $table->string('rating', 12)->nullable();
            $table->text('manager_notes');
            $table->text('report_notes')->nullable();
            $table->timestamp('report_notes_at')->nullable();
            $table->date('next_on')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'kind', 'held_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('one_to_ones');
    }
};
