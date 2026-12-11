<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Roll calls live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Fire roll calls: everyone who may be on site when the alarm sounds
     * (staff, visitors and contractors), ticked off at the assembly point.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('roll_calls', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->foreignId('started_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('roll_call_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('roll_call_id')->constrained('roll_calls')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->string('detail', 200)->nullable();
            $table->string('status', 10)->nullable();
            $table->dateTime('marked_at')->nullable();
            $table->foreignId('marked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['roll_call_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('roll_call_entries');
        Schema::connection($this->getConnection())->dropIfExists('roll_calls');
    }
};
