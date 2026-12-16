<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tickets live on their own connection (Oracle by default), see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    /**
     * First reply time, "waiting until" dates, the requester's rating, edited
     * replies and links between related tickets.
     */
    public function up(): void
    {
        $usersAreHere = $this->getConnection() === config('fortvale.connections.people');

        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->timestamp('first_replied_at')->nullable();
            $table->date('waiting_until')->nullable()->index();
            $table->string('satisfaction', 10)->nullable();
            $table->string('satisfaction_note', 500)->nullable();
            $table->timestamp('rated_at')->nullable();
        });

        Schema::connection($this->getConnection())->table('ticket_activities', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable();
        });

        // Tickets answered before this: their first reply is their earliest reply not by the requester.
        DB::connection($this->getConnection())->table('tickets')->update([
            'first_replied_at' => DB::raw("(select min(a.created_at) from ticket_activities a where a.ticket_id = tickets.id and a.type = 'comment' and (a.user_id is null or a.user_id <> tickets.requester_id))"),
        ]);

        // One row per pair, the lower ticket number first.
        Schema::connection($this->getConnection())->create('ticket_links', function (Blueprint $table) use ($usersAreHere) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_id')->constrained('tickets')->cascadeOnDelete();

            if ($usersAreHere) {
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            } else {
                $table->unsignedBigInteger('user_id')->nullable()->index();
            }

            $table->timestamps();
            $table->unique(['ticket_id', 'related_id'], 'ticket_links_pair_unique');
            $table->index('related_id', 'ticket_links_related_index');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('ticket_links');

        Schema::connection($this->getConnection())->table('ticket_activities', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });

        Schema::connection($this->getConnection())->table('tickets', function (Blueprint $table) {
            $table->dropIndex(['waiting_until']);
            $table->dropColumn(['first_replied_at', 'waiting_until', 'satisfaction', 'satisfaction_note', 'rated_at']);
        });
    }
};
