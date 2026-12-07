<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Notifications live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Laravel's database notifications (the bell), and which reminders have
     * gone out so the daily run sends each one once.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('sent_reminders', function (Blueprint $table) {
            $table->id();
            $table->string('reminder_key', 120)->unique();
            $table->timestamp('sent_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('sent_reminders');
        Schema::connection($this->getConnection())->dropIfExists('notifications');
    }
};
