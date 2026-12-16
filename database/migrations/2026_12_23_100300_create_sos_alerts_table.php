<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * SOS alerts: someone pressed the panic button. Open until someone who
     * can help marks it resolved.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('sos_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('lone_work_session_id')->nullable()->constrained('lone_work_sessions')->nullOnDelete();
            $table->string('location', 160)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->unsignedInteger('accuracy_metres')->nullable();
            $table->timestamp('raised_at');
            $table->foreignId('acknowledged_by_id')->nullable()->constrained('users');
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('resolved_by_id')->nullable()->constrained('users');
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolve_note', 200)->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'raised_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('sos_alerts');
    }
};
