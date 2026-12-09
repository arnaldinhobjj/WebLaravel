<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inductions live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Site safety inductions, for staff or for named contractors.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('site_inductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->cascadeOnDelete();
            $table->string('contractor_name', 80)->nullable();
            $table->string('company', 80)->nullable();
            $table->date('inducted_on');
            $table->date('expires_on');
            $table->foreignId('inducted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->unique(['contractor_name', 'company']);
            $table->index('expires_on');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('site_inductions');
    }
};
