<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Right-to-work checks live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Each right-to-work check made on someone, what it was made against,
     * and when a time-limited permission runs out.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('right_to_work_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('checked_on');
            $table->string('method', 20);
            $table->string('document', 30);
            $table->date('expires_on')->nullable();
            $table->string('notes', 300)->nullable();
            $table->foreignId('checked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'checked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('right_to_work_checks');
    }
};
