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
     * Webhook posts that didn't get through, to try again later
     * (`webhooks:retry`, run by the scheduler).
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('webhook_retries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_id')->constrained()->cascadeOnDelete();
            $table->string('event', 60);
            $table->text('body');
            $table->unsignedTinyInteger('attempts')->default(1);
            $table->timestamp('retry_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('webhook_retries');
    }
};
