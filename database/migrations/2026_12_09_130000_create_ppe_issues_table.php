<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The PPE log lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Personal protective equipment handed to people: what, which size, when,
     * when to replace it and when it came back.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('ppe_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('description', 80)->nullable();
            $table->string('size', 20)->nullable();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->date('issued_on');
            $table->date('replace_by')->nullable();
            $table->date('returned_on')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('issued_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'returned_on']);
            $table->index('replace_by');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('ppe_issues');
    }
};
