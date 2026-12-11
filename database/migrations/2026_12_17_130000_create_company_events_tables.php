<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Events live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Company events (socials, training days, open days) with an optional
     * cap on places, and who has signed up or is on the waiting list.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('company_events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('location', 150)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->dateTime('signups_close_at')->nullable();
            $table->string('ask', 150)->nullable();
            $table->foreignId('organiser_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index('starts_at');
        });

        Schema::connection($this->getConnection())->create('company_event_signups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_event_id')->constrained('company_events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 10);
            $table->string('answer', 200)->nullable();
            $table->timestamps();
            $table->unique(['company_event_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('company_event_signups');
        Schema::connection($this->getConnection())->dropIfExists('company_events');
    }
};
