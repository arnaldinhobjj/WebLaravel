<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Equipment lives with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * The equipment register, and which work orders and maintenance tasks
     * are about which piece of equipment.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('equipment', function (Blueprint $table) {
            $table->id();
            $table->string('asset_tag', 30)->unique();
            $table->string('name', 120);
            $table->string('category', 20);
            $table->string('serial', 80)->nullable();
            $table->string('status', 20)->default('in_use');
            $table->foreignId('building_id')->nullable()->constrained('buildings')->nullOnDelete();
            $table->string('location', 120)->nullable();
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->date('purchased_on')->nullable();
            $table->unsignedBigInteger('purchase_cost_cents')->nullable();
            $table->date('warranty_ends_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'name']);
        });

        $schema->table('work_orders', function (Blueprint $table) {
            $table->foreignId('equipment_id')->nullable()->constrained('equipment')->nullOnDelete();
        });

        $schema->table('maintenance_tasks', function (Blueprint $table) {
            $table->foreignId('equipment_id')->nullable()->constrained('equipment')->nullOnDelete();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->table('maintenance_tasks', fn (Blueprint $table) => $table->dropConstrainedForeignId('equipment_id'));
        $schema->table('work_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('equipment_id'));
        $schema->dropIfExists('equipment');
    }
};
