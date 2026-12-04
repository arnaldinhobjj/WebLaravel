<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Access control lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Badges, keys and fobs issued to people, the buildings they open, and
     * whether they came back.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('access_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('number', 50)->index();
            $table->boolean('all_buildings')->default(false);
            $table->date('issued_on');
            $table->date('expires_on')->nullable();
            $table->date('returned_on')->nullable();
            $table->date('lost_on')->nullable();
            $table->foreignId('issued_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        $schema->create('access_credential_building', function (Blueprint $table) {
            $table->foreignId('access_credential_id')->constrained('access_credentials')->cascadeOnDelete();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->primary(['access_credential_id', 'building_id']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('access_credential_building');
        $schema->dropIfExists('access_credentials');
    }
};
