<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lost property lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Things found on site: where, where they are kept, and whether they went back to their owner.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('lost_items', function (Blueprint $table) {
            $table->id();
            $table->string('description', 160);
            $table->string('category', 20);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('found_where', 120)->nullable();
            $table->dateTime('found_at');
            $table->foreignId('logged_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kept_in', 80)->nullable();
            $table->string('status', 10)->default('held');
            $table->string('returned_to', 120)->nullable();
            $table->string('outcome_note', 200)->nullable();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'found_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('lost_items');
    }
};
