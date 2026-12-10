<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yard trailers live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Trailers in the yard, from the gate in to the gate out. on_yard_number
     * is the trailer's number while it's here and null once it leaves, and
     * loading_dock_id is cleared when it comes off a dock, so the unique
     * indexes stop one trailer being checked in twice or two trailers
     * sharing a dock.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('yard_trailers', function (Blueprint $table) {
            $table->id();
            $table->string('trailer_number', 30);
            $table->string('on_yard_number', 30)->nullable()->unique();
            $table->string('haulier', 120);
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->string('bay', 20)->nullable();
            $table->string('purpose', 12);
            $table->string('load', 8);
            $table->string('seal_number', 30)->nullable();
            $table->foreignId('loading_dock_id')->nullable()->unique()->constrained('loading_docks')->nullOnDelete();
            $table->dateTime('arrived_at');
            $table->dateTime('departed_at')->nullable();
            $table->string('departure_seal', 30)->nullable();
            $table->string('notes', 300)->nullable();
            $table->foreignId('checked_in_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_out_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['departed_at', 'arrived_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('yard_trailers');
    }
};
