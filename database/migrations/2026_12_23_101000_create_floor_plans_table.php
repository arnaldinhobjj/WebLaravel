<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Floor plans live with the people data, like desks and rooms, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Floor plans: a picture of a floor with desks and rooms pinned on it,
     * as a percentage across and down, so people can book from the map.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('floor_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->timestamps();
        });

        foreach (['desks', 'rooms'] as $place) {
            Schema::connection($this->getConnection())->table($place, function (Blueprint $table) {
                $table->foreignId('floor_plan_id')->nullable()->constrained('floor_plans')->nullOnDelete();
                $table->decimal('map_x', 5, 2)->nullable();
                $table->decimal('map_y', 5, 2)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['desks', 'rooms'] as $place) {
            Schema::connection($this->getConnection())->table($place, function (Blueprint $table) {
                $table->dropConstrainedForeignId('floor_plan_id');
                $table->dropColumn(['map_x', 'map_y']);
            });
        }
        Schema::connection($this->getConnection())->dropIfExists('floor_plans');
    }
};
