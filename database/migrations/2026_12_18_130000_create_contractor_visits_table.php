<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contractor visits live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Contractors signed in to work on site: who, for which company, what
     * work and where, who's looking after them, and when they left.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('contractor_visits', function (Blueprint $table) {
            $table->id();
            $table->string('company', 120);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('contact_name', 120);
            $table->string('phone', 40)->nullable();
            $table->unsignedTinyInteger('headcount')->default(1);
            $table->string('work', 300);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->foreignId('host_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('rams_checked')->default(false);
            $table->boolean('inducted')->default(false);
            $table->dateTime('signed_in_at');
            $table->dateTime('expected_out_at')->nullable();
            $table->dateTime('signed_out_at')->nullable();
            $table->foreignId('signed_in_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->index(['signed_out_at', 'signed_in_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('contractor_visits');
    }
};
