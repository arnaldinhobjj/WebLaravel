<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The knowledge base lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * An article can be the in-page help for one area of Fort Vale, named
     * by the start of its route names, like "visitors".
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('kb_articles', function (Blueprint $table) {
            $table->string('help_for', 60)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('kb_articles', function (Blueprint $table) {
            $table->dropIndex(['help_for']);
            $table->dropColumn('help_for');
        });
    }
};
