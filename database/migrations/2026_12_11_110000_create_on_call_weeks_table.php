<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The rota lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Who is on call each week, Monday to Sunday.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('on_call_weeks', function (Blueprint $table) {
            $table->id();
            $table->date('week_starting')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('phone', 30)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('on_call_weeks');
    }
};
