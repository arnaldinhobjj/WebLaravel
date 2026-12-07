<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The key register lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Physical keys (a key may have several copies) and who has been given one.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('site_keys', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('opens', 160);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->unsignedSmallInteger('copies')->default(1);
            $table->boolean('restricted')->default(false);
            $table->string('kept_in', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('key_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_key_id')->constrained('site_keys')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('issued_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_back_on')->nullable();
            $table->string('purpose', 200)->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('received_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['site_key_id', 'returned_at']);
            $table->index(['user_id', 'returned_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('key_issues');
        Schema::connection($this->getConnection())->dropIfExists('site_keys');
    }
};
