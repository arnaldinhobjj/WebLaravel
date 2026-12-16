<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Settings live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Addresses in other systems that Fort Vale tells when something happens,
     * such as an incident being reported or a ticket closed.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->text('url');
            $table->text('secret');
            $table->json('events');
            $table->boolean('active')->default(true);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedSmallInteger('last_status')->nullable();
            $table->string('last_error', 200)->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('webhooks');
    }
};
