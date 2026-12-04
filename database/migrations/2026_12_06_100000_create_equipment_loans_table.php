<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Equipment lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Who borrowed a piece of equipment, until when, and when it came back.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('equipment_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('lent_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('purpose', 200)->nullable();
            $table->date('due_back_on')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('returned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('return_note', 200)->nullable();
            $table->timestamps();

            $table->index(['equipment_id', 'returned_at']);
            $table->index(['user_id', 'returned_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('equipment_loans');
    }
};
