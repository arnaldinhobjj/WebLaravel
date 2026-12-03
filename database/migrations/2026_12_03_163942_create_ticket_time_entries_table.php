<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Time entries live next to their tickets (Oracle by default), see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    /**
     * Time spent working on a ticket, logged by the people working on it.
     */
    public function up(): void
    {
        // A foreign key can't point at another database server, so the link
        // to users is only enforced when tickets and users share a connection.
        $usersAreHere = $this->getConnection() === config('fortvale.connections.people');

        Schema::connection($this->getConnection())->create('ticket_time_entries', function (Blueprint $table) use ($usersAreHere) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();

            if ($usersAreHere) {
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            } else {
                $table->unsignedBigInteger('user_id')->nullable()->index();
            }

            $table->unsignedInteger('minutes');
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('ticket_time_entries');
    }
};
