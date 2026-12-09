<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * First aid lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * First aid kits and their monthly checks, and the treatment log.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('first_aid_kits', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('location', 120);
            $table->timestamps();
        });

        $schema->create('first_aid_kit_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('first_aid_kit_id')->constrained('first_aid_kits')->cascadeOnDelete();
            $table->timestamp('checked_at');
            $table->boolean('fully_stocked');
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['first_aid_kit_id', 'checked_at']);
        });

        $schema->create('first_aid_treatments', function (Blueprint $table) {
            $table->id();
            $table->timestamp('occurred_at');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('patient_name', 120)->nullable();
            $table->string('location', 120)->nullable();
            $table->string('injury', 200);
            $table->string('treatment', 300);
            $table->string('outcome', 20);
            $table->foreignId('treated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('first_aid_treatments');
        $schema->dropIfExists('first_aid_kit_checks');
        $schema->dropIfExists('first_aid_kits');
    }
};
