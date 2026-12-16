<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The recycle bin: a copy of each deleted record, and of the rows the
     * database deleted with it, kept for 30 days so it can be put back.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('deleted_records', function (Blueprint $table) {
            $table->id();
            $table->string('model', 150);
            $table->string('record_key', 64);
            $table->string('label', 200);
            $table->longText('snapshot');
            $table->boolean('is_complete')->default(true);
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['model', 'record_key']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('deleted_records');
    }
};
