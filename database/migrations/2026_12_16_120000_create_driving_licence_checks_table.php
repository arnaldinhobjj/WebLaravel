<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Licence checks live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Driving licence checks for people who drive for work: what they may
     * drive, their penalty points, and when the photocard runs out.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('driving_licence_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('checked_on');
            $table->boolean('valid');
            $table->string('categories', 60);
            $table->unsignedTinyInteger('points')->default(0);
            $table->date('licence_expires_on')->nullable();
            $table->string('notes', 300)->nullable();
            $table->foreignId('checked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'checked_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('driving_licence_checks');
    }
};
