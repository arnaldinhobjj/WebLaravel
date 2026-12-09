<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gritting lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Winter gritting: the paths and car parks to grit, each run with the
     * salt it used, and salt deliveries, so the stock left is known.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('gritting_areas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('gritting_runs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('done_at');
            $table->json('areas');
            $table->unsignedInteger('salt_kg');
            $table->decimal('air_temp_c', 4, 1)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('done_at');
        });

        Schema::connection($this->getConnection())->create('salt_deliveries', function (Blueprint $table) {
            $table->id();
            $table->date('delivered_on');
            $table->unsignedInteger('kg');
            $table->string('supplier', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('salt_deliveries');
        Schema::connection($this->getConnection())->dropIfExists('gritting_runs');
        Schema::connection($this->getConnection())->dropIfExists('gritting_areas');
    }
};
