<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Roll calls live with people, see config/fortvale.php.
     */
    public function getConnection(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * Only one roll call can run at a time: is_running is set while it's
     * open and cleared when it finishes, and the unique index stops two
     * wardens starting one each at the same moment.
     */
    public function up(): void
    {
        Schema::connection($this->getConnection())->table('roll_calls', function (Blueprint $table) {
            $table->boolean('is_running')->nullable()->unique();
        });

        $running = DB::connection($this->getConnection())->table('roll_calls')->whereNull('finished_at')->orderByDesc('started_at')->orderByDesc('id')->value('id');
        if ($running !== null) {
            DB::connection($this->getConnection())->table('roll_calls')->where('id', $running)->update(['is_running' => true]);
        }
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('roll_calls', function (Blueprint $table) {
            $table->dropUnique(['is_running']);
            $table->dropColumn('is_running');
        });
    }
};
