<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Patrols live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Patrol routes and their checkpoints, and each patrol walked with the
     * checkpoints ticked on the way.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('patrol_routes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('description', 255)->nullable();
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->unsignedSmallInteger('every_hours')->nullable();
            $table->timestamps();
        });

        $schema->create('patrol_checkpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patrol_route_id')->constrained('patrol_routes')->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        $schema->create('patrols', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patrol_route_id')->constrained('patrol_routes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable()->index();
            $table->unsignedSmallInteger('missed_count')->default(0);
            $table->unsignedSmallInteger('problem_count')->default(0);
            $table->timestamps();
        });

        $schema->create('patrol_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patrol_id')->constrained('patrols')->cascadeOnDelete();
            $table->foreignId('patrol_checkpoint_id')->nullable()->constrained('patrol_checkpoints')->nullOnDelete();
            $table->string('checkpoint_name', 120);
            $table->timestamp('checked_at');
            $table->string('note', 500)->nullable();
            $table->boolean('problem')->default(false);
            $table->timestamps();
            $table->unique(['patrol_id', 'patrol_checkpoint_id']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('patrol_checks');
        $schema->dropIfExists('patrols');
        $schema->dropIfExists('patrol_checkpoints');
        $schema->dropIfExists('patrol_routes');
    }
};
