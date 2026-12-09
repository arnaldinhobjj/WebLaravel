<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The in/out board lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Where each person is on a day: in the office, at home, on another site
     * or out, with a short note. One entry per person per day.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('whereabouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('on_date');
            $table->string('status', 20);
            $table->string('note', 120)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'on_date']);
            $table->index('on_date');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('whereabouts');
    }
};
