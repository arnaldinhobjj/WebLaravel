<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Handover notes live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Notes left at the end of a shift for the next one, with anything that
     * needs following up kept open until someone resolves it.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('handover_notes', function (Blueprint $table) {
            $table->id();
            $table->string('shift', 10);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('written_at');
            $table->text('body');
            $table->string('follow_up', 300)->nullable();
            $table->foreignId('acknowledged_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('resolved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index('written_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('handover_notes');
    }
};
