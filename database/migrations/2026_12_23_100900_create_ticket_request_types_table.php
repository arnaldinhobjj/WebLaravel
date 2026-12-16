<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tickets live on their own connection (Oracle by default), see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    /**
     * The request catalogue: a form per kind of request, with its own questions.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('ticket_request_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('description', 300)->nullable();
            $table->string('category', 20);
            $table->string('priority', 10)->default('normal');
            $table->json('fields')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('request_type_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->dropIndex(['request_type_id']);
            $table->dropColumn('request_type_id');
        });
        Schema::connection($this->getConnection())->dropIfExists('ticket_request_types');
    }
};
