<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Toolbox talks live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Short safety talks given to a group on the shop floor, and who heard
     * each one.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('toolbox_talks', function (Blueprint $table) {
            $table->id();
            $table->string('topic', 160);
            $table->date('given_on');
            $table->foreignId('given_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('given_on');
        });

        Schema::connection($this->getConnection())->create('toolbox_talk_attendees', function (Blueprint $table) {
            $table->foreignId('toolbox_talk_id')->constrained('toolbox_talks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['toolbox_talk_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('toolbox_talk_attendees');
        Schema::connection($this->getConnection())->dropIfExists('toolbox_talks');
    }
};
