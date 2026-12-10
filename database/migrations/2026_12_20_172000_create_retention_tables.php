<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The retention schedule lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * How long each kind of record is kept and how it's got rid of, with
     * a log of each disposal.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('retention_rules', function (Blueprint $table) {
            $table->id();
            $table->string('record', 150);
            $table->string('category', 20);
            $table->unsignedSmallInteger('keep_months');
            $table->string('from_event', 150);
            $table->string('reason', 500)->nullable();
            $table->string('disposal', 12);
            $table->unsignedSmallInteger('dispose_every_months')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('last_reviewed_on')->nullable();
            $table->timestamps();
            $table->index('category');
        });

        Schema::connection($this->getConnection())->create('retention_disposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retention_rule_id')->constrained('retention_rules')->cascadeOnDelete();
            $table->date('disposed_on');
            $table->string('what', 300);
            $table->string('method', 12);
            $table->string('certificate_reference', 60)->nullable();
            $table->foreignId('witnessed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disposed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['retention_rule_id', 'disposed_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('retention_disposals');
        Schema::connection($this->getConnection())->dropIfExists('retention_rules');
    }
};
