<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The substances register lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Hazardous substances kept on site (COSHH): what they are, their
     * hazards, where they are stored, how to handle them and when the
     * safety data sheet was last checked. Data sheets are attachments
     * (attachable_type "substance").
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('substances', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('supplier', 120)->nullable();
            $table->json('hazards');
            $table->string('stored_at', 120);
            $table->string('quantity', 60)->nullable();
            $table->string('used_for', 200)->nullable();
            $table->text('controls')->nullable();
            $table->text('first_aid')->nullable();
            $table->date('reviewed_on')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['archived_at', 'reviewed_on']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('substances');
    }
};
