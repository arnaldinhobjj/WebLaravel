<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Courses and certificates people complete, and how long they stay valid.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('training_courses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('valid_for_months')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('training_courses');
    }
};
