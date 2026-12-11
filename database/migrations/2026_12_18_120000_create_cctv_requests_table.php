<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CCTV requests live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Requests to view or copy CCTV footage: why, which cameras and times,
     * who decided, who it was given to, and when the copy was deleted.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('cctv_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requester_name', 120)->nullable();
            $table->string('reason', 20);
            $table->string('cameras', 200);
            $table->dateTime('footage_from');
            $table->dateTime('footage_to');
            $table->string('details', 1000)->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->string('released_to', 120)->nullable();
            $table->string('release_method', 20)->nullable();
            $table->dateTime('released_at')->nullable();
            $table->date('keep_until')->nullable();
            $table->dateTime('copy_deleted_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('cctv_requests');
    }
};
