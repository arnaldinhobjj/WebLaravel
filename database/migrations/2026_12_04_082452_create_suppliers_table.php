<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Suppliers live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The companies Fort Vale buys from, and whether they may still be used.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('category', 30);
            $table->string('status', 20)->default('approved');
            $table->string('contact_name', 120)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('account_number', 60)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('suppliers');
    }
};
