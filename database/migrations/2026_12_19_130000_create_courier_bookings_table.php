<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Courier bookings live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Parcels going out: asked for by anyone, booked with a carrier by the
     * mailroom, and followed until delivered.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('courier_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient', 120);
            $table->string('address', 500);
            $table->string('postcode', 12);
            $table->string('phone', 30)->nullable();
            $table->string('contents', 200);
            $table->unsignedSmallInteger('parcels');
            $table->decimal('weight_kg', 7, 2)->nullable();
            $table->string('service', 20);
            $table->date('needed_by')->nullable();
            $table->string('status', 12)->default('requested');
            $table->string('carrier', 20)->nullable();
            $table->string('tracking_number', 60)->nullable();
            $table->unsignedInteger('cost_cents')->nullable();
            $table->date('collection_on')->nullable();
            $table->foreignId('booked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('delivered_on')->nullable();
            $table->string('status_note', 300)->nullable();
            $table->timestamps();
            $table->index(['status', 'collection_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('courier_bookings');
    }
};
