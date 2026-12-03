<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Email templates live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The built-in email for someone @mentioned in a ticket reply.
     */
    public function up(): void
    {
        if (DB::connection($this->getConnection())->table('email_templates')->where('key', 'ticket.mentioned')->exists()) {
            return;
        }

        DB::connection($this->getConnection())->table('email_templates')->insert([
            'key' => 'ticket.mentioned',
            'name' => 'You were mentioned on a ticket',
            'subject' => '${{ actor.name }} mentioned you on #${{ ticket.id }}: ${{ ticket.subject }}',
            'body' => "Hi \${{ recipient.name }},\n\n\${{ actor.name }} mentioned you on ticket #\${{ ticket.id }}:\n\n\${{ reply.body }}\n\nYou now follow this ticket, so you'll hear about replies and status changes. Open it: \${{ ticket.url }}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->table('email_templates')->where('key', 'ticket.mentioned')->delete();
    }
};
