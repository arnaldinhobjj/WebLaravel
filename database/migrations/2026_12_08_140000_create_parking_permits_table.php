<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Parking permits live with the people data, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Which vehicles may park where, for whom and until when.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->create('parking_permits', function (Blueprint $table) {
            $table->id();
            $table->string('registration', 12);
            $table->string('vehicle', 60)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('holder_name', 120)->nullable();
            $table->string('car_park', 20);
            $table->date('valid_from');
            $table->date('valid_until');
            $table->foreignId('issued_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 200)->nullable();
            $table->timestamps();

            $table->index('registration');
            $table->index(['revoked_at', 'valid_until']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('parking_permits');
    }
};
