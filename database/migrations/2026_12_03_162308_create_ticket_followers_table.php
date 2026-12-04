<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Followers live next to their tickets (Oracle by default), see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    /**
     * People following a ticket get its reply and status emails.
     */
    public function up(): void
    {
        // A foreign key can't point at another database server, so the link
        // to users is only enforced when tickets and users share a connection.
        $usersAreHere = $this->getConnection() === config('fortvale.connections.people');

        Schema::connection($this->getConnection())->create('ticket_followers', function (Blueprint $table) use ($usersAreHere) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();

            if ($usersAreHere) {
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            } else {
                $table->unsignedBigInteger('user_id')->index();
            }

            $table->timestamps();
            $table->unique(['ticket_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('ticket_followers');
    }
};
