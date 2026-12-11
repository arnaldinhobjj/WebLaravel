<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lock-up checks live with buildings, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * What to check when a building is locked up at night (for every
     * building or just one), and each lock-up with what was found.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('lockup_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('lockup_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->foreignId('checked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('checked_at');
            $table->boolean('alarm_set');
            $table->unsignedSmallInteger('problems')->default(0);
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->index(['building_id', 'checked_at']);
        });

        Schema::connection($this->getConnection())->create('lockup_check_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lockup_check_id')->constrained('lockup_checks')->cascadeOnDelete();
            $table->string('point', 120);
            $table->boolean('is_secure');
            $table->string('note', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('lockup_check_items');
        Schema::connection($this->getConnection())->dropIfExists('lockup_checks');
        Schema::connection($this->getConnection())->dropIfExists('lockup_points');
    }
};
