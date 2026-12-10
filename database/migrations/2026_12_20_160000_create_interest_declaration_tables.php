<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Declarations live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Interests someone has outside their job that could clash with it,
     * reviewed by a manager, and each person's yearly confirmation that what
     * they have declared is up to date.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('interest_declarations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 12);
            $table->string('party', 150);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('details', 1000);
            $table->date('started_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'ended_on']);
            $table->index(['supplier_id', 'ended_on']);
        });

        Schema::connection($this->getConnection())->create('interest_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('confirmed_on');
            $table->boolean('nothing_to_declare')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'confirmed_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('interest_confirmations');
        Schema::connection($this->getConnection())->dropIfExists('interest_declarations');
    }
};
