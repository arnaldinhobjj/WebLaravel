<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whistleblowing lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Concerns raised in confidence, by name or anonymously. An anonymous
     * report stores no reporter at all: they follow it up with its
     * reference and a code only they were shown, kept here as a hash.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('whistleblowing_reports', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->string('category', 20);
            $table->string('summary', 150);
            $table->text('details');
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('anonymous')->default(false);
            $table->string('access_code_hash')->nullable();
            $table->string('status', 12);
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('handler_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('outcome')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::connection($this->getConnection())->create('whistleblowing_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whistleblowing_report_id')->constrained('whistleblowing_reports')->cascadeOnDelete();
            $table->boolean('from_reporter');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('whistleblowing_messages');
        Schema::connection($this->getConnection())->dropIfExists('whistleblowing_reports');
    }
};
