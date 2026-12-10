<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Leavers live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The standard leaver tasks, and a checklist per leaver copied from them.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('leaver_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120)->unique();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('leaver_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->date('leaves_on');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::connection($this->getConnection())->create('leaver_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leaver_checklist_id')->constrained('leaver_checklists')->cascadeOnDelete();
            $table->string('title', 120);
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('done_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('done_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('leaver_items');
        Schema::connection($this->getConnection())->dropIfExists('leaver_checklists');
        Schema::connection($this->getConnection())->dropIfExists('leaver_tasks');
    }
};
