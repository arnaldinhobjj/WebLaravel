<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Thank-yous live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Public thank-yous from one colleague to another.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('thanks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_id')->constrained('users')->cascadeOnDelete();
            $table->string('value', 20);
            $table->string('message', 300);
            $table->timestamps();

            $table->index(['to_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('thanks');
    }
};
