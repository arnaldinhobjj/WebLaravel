<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buildings live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The buildings and sites that maintenance, incidents and work orders happen in.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('buildings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('code', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->unsignedSmallInteger('floors')->nullable();
            $table->foreignId('contact_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('buildings');
    }
};
