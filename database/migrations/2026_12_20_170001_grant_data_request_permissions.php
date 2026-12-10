<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data requests hold personal details, so only those who read the
 * compliance report handle them.
 */
return new class extends Migration
{
    private const ADDED = ['data_requests.view', 'data_requests.create', 'data_requests.edit'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];
            if (! in_array('reports.compliance', $permissions, true)) {
                continue;
            }

            $merged = array_values(array_unique([...$permissions, ...self::ADDED]));
            if ($merged !== $permissions) {
                DB::table('tags')->where('id', $tag->id)->update(['permissions' => json_encode($merged)]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = array_values(array_diff(json_decode($tag->permissions, true) ?: [], self::ADDED));
            DB::table('tags')->where('id', $tag->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
