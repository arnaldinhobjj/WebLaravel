<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lives with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Extra fields admins add to a kind of record, such as equipment or
     * suppliers, and what was filled in for each record.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->string('area', 30);
            $table->string('label', 80);
            $table->string('type', 20);
            $table->text('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['area', 'position']);
        });

        Schema::connection($this->getConnection())->create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_field_id')->constrained('custom_fields')->cascadeOnDelete();
            $table->unsignedBigInteger('record_id');
            $table->text('value');
            $table->timestamps();
            $table->unique(['custom_field_id', 'record_id']);
            $table->index('record_id');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('custom_field_values');
        Schema::connection($this->getConnection())->dropIfExists('custom_fields');
    }
};
