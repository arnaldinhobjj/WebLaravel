<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lockers live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Banks of lockers, and who has each locker. A person holds at most one.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('locker_banks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('location', 120);
            $table->string('prefix', 6);
            $table->timestamps();
        });

        $schema->create('lockers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('locker_bank_id')->constrained('locker_banks')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->date('assigned_on')->nullable();
            $table->boolean('out_of_order')->default(false);
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->unique(['locker_bank_id', 'number']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('lockers');
        $schema->dropIfExists('locker_banks');
    }
};
