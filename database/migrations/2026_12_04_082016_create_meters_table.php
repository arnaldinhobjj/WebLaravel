<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Utilities live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Electricity, gas and water meters, and the readings taken from them.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('meters', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('utility', 20);
            $table->string('unit', 20);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('serial', 60)->nullable();
            $table->unsignedSmallInteger('read_every_days')->default(30);
            $table->timestamps();
        });

        $schema->create('meter_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meter_id')->constrained('meters')->cascadeOnDelete();
            $table->date('read_on');
            $table->decimal('value', 14, 2);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['meter_id', 'read_on']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('meter_readings');
        $schema->dropIfExists('meters');
    }
};
