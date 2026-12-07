<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The waste log lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Each collection of waste from site: the stream, its weight and the
     * waste transfer note that came with it.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('waste_collections', function (Blueprint $table) {
            $table->id();
            $table->date('collected_on');
            $table->string('stream', 20);
            $table->decimal('weight_kg', 10, 1);
            $table->string('contractor', 80)->nullable();
            $table->string('transfer_note', 40)->nullable();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('collected_on');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('waste_collections');
    }
};
