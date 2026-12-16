<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inspections live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Follow-up questions: an item asked only when the item it follows got a
     * certain answer (fail, unless the checklist says otherwise).
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('inspection_items', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->constrained('inspection_items')->cascadeOnDelete();
            $table->string('show_when', 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('inspection_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('show_when');
        });
    }
};
