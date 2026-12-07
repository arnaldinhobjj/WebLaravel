<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Policies live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Company policies with numbered versions, and who confirmed they had read
     * which version.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('policy_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160)->unique();
            $table->string('summary', 300)->nullable();
            $table->foreignId('tag_id')->nullable()->constrained('tags')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->text('body');
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('policy_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_document_id')->constrained('policy_documents')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->text('body');
            $table->string('changes', 300)->nullable();
            $table->foreignId('published_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');

            $table->unique(['policy_document_id', 'version']);
        });

        Schema::connection($this->getConnection())->create('policy_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_document_id')->constrained('policy_documents')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('acknowledged_at');

            $table->unique(['policy_document_id', 'version', 'user_id'], 'policy_acknowledgements_unique');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('policy_acknowledgements');
        Schema::connection($this->getConnection())->dropIfExists('policy_versions');
        Schema::connection($this->getConnection())->dropIfExists('policy_documents');
    }
};
