<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Exit interviews live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * One exit interview per leaver checklist: why they're leaving, whether
     * they'd come back and anything else they said.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('exit_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leaver_checklist_id')->unique()->constrained('leaver_checklists')->cascadeOnDelete();
            $table->date('held_on');
            $table->foreignId('held_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('reasons');
            $table->string('would_return', 5);
            $table->text('comments')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('exit_interviews');
    }
};
