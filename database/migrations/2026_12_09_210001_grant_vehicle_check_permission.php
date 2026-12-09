<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Whoever can see the fleet can do walkaround checks.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];
            if (in_array('fleet.view', $permissions, true) && ! in_array('fleet.check', $permissions, true)) {
                DB::table('tags')->where('id', $tag->id)->update(['permissions' => json_encode([...$permissions, 'fleet.check'])]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = array_values(array_diff(json_decode($tag->permissions, true) ?: [], ['fleet.check']));
            DB::table('tags')->where('id', $tag->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
