<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inspections live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Checklist templates, inspections carried out from them item by item, and
     * a link from a corrective action back to the inspection item that failed.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('inspection_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('description', 300)->nullable();
            $table->json('items');
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_template_id')->nullable()->constrained('inspection_templates')->nullOnDelete();
            $table->string('title', 120);
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 160)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('completed_at');
        });

        Schema::connection($this->getConnection())->create('inspection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('question', 200);
            $table->string('result', 10)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->index(['inspection_id', 'position']);
        });

        Schema::connection($this->getConnection())->table('corrective_actions', function (Blueprint $table) {
            $table->foreignId('inspection_item_id')->nullable()->constrained('inspection_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('corrective_actions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inspection_item_id');
        });
        Schema::connection($this->getConnection())->dropIfExists('inspection_items');
        Schema::connection($this->getConnection())->dropIfExists('inspections');
        Schema::connection($this->getConnection())->dropIfExists('inspection_templates');
    }
};
