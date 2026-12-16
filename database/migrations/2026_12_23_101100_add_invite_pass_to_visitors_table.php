<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Visitors and email templates live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * An expected visitor's email and the code on their pass, which they
     * show (or scan) at reception; and the built-in invite email.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('visitors', function (Blueprint $table) {
            $table->string('email', 190)->nullable();
            $table->string('pass_code', 12)->nullable()->unique();
            $table->timestamp('invited_at')->nullable();
        });

        if (DB::connection($this->getConnection())->table('email_templates')->where('key', 'visitor.invite')->exists()) {
            return;
        }

        DB::connection($this->getConnection())->table('email_templates')->insert([
            'key' => 'visitor.invite',
            'name' => 'Visitor invite with pass',
            'subject' => 'Your visit to Fort Vale',
            'body' => "Hi \${{ visitor.name }},\n\n\${{ host.name }} is expecting you on \${{ visitor.when }}.\n\nWhen you arrive, scan your pass on the reception tablet or show it at the desk. Your pass code is \${{ visitor.pass_code }}.\n\nYour pass: \${{ visitor.pass_url }}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->table('email_templates')->where('key', 'visitor.invite')->delete();

        Schema::connection($this->getConnection())->table('visitors', function (Blueprint $table) {
            $table->dropUnique(['pass_code']);
            $table->dropColumn(['email', 'pass_code', 'invited_at']);
        });
    }
};
