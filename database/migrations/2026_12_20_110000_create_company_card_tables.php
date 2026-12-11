<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Company cards live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Company credit cards and the lines on their statements: the holder
     * says what each was for and attaches the receipt (attachable_type
     * "card_transaction"), and finance approve or query it.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('company_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('holder_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('last_four', 4);
            $table->unsignedInteger('monthly_limit_cents')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('card_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_card_id')->constrained('company_cards')->cascadeOnDelete();
            $table->date('spent_on');
            $table->string('merchant', 120);
            $table->integer('amount_cents');
            $table->string('purpose', 200)->nullable();
            $table->string('category', 20)->nullable();
            $table->string('status', 12)->default('unexplained');
            $table->string('query_note', 300)->nullable();
            $table->timestamp('explained_at')->nullable();
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('added_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_card_id', 'spent_on']);
            $table->index(['status', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('card_transactions');
        Schema::connection($this->getConnection())->dropIfExists('company_cards');
    }
};
