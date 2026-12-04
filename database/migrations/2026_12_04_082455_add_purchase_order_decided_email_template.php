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
     * The built-in email to a requester when their purchase order is approved or rejected.
     */
    public function up(): void
    {
        if (DB::connection($this->getConnection())->table('email_templates')->where('key', 'purchase_order.decided')->exists()) {
            return;
        }

        DB::connection($this->getConnection())->table('email_templates')->insert([
            'key' => 'purchase_order.decided',
            'name' => 'Your purchase order was approved or rejected',
            'subject' => 'Purchase order #${{ order.id }} ${{ order.decision }}',
            'body' => "Hi \${{ recipient.name }},\n\n\${{ actor.name }} \${{ order.decision }} your purchase order #\${{ order.id }} \"\${{ order.title }}\".\n\nSupplier: \${{ order.supplier }}\nTotal: \${{ order.total }}\nNote: \${{ order.note }}\n\n\${{ order.url }}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->table('email_templates')->where('key', 'purchase_order.decided')->delete();
    }
};
