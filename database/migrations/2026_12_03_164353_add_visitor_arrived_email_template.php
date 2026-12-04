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
     * The built-in email to a host when their visitor signs in.
     */
    public function up(): void
    {
        if (DB::connection($this->getConnection())->table('email_templates')->where('key', 'visitor.arrived')->exists()) {
            return;
        }

        DB::connection($this->getConnection())->table('email_templates')->insert([
            'key' => 'visitor.arrived',
            'name' => 'Your visitor has arrived',
            'subject' => '${{ visitor.name }} has arrived',
            'body' => "Hi \${{ recipient.name }},\n\n\${{ visitor.name }} has signed in at reception and is waiting for you.\n\nCompany: \${{ visitor.company }}\nPurpose: \${{ visitor.purpose }}\nBadge: \${{ visitor.badge }}\nSigned in by: \${{ actor.name }}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->table('email_templates')->where('key', 'visitor.arrived')->delete();
    }
};
