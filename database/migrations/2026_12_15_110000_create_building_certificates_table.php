<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Building certificates live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The statutory and service certificates each building needs: gas
     * safety, electrical installation, EPC, fire alarm and sprinkler
     * services and the like, each with its expiry date.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('building_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('reference', 60)->nullable();
            $table->date('issued_on');
            $table->date('expires_on');
            $table->string('issued_by', 120)->nullable();
            $table->boolean('satisfactory')->default(true);
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['building_id', 'kind', 'issued_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('building_certificates');
    }
};
