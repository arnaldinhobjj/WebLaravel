<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * People data lives on its own connection, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Reports people have asked to be emailed as a PDF, weekly or monthly.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('report_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('report', 40);
            $table->string('frequency', 10);
            $table->date('last_sent_on')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'report']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('report_subscriptions');
    }
};
