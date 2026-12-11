<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Everyone can see their own plan and the plans they are a buddy for.
 * Fire wardens (fire safety view) see every plan; the tags that keep the
 * fire safety records write them.
 */
return new class extends Migration
{
    private const ADDED = ['peeps.view', 'peeps.view_all', 'peeps.edit'];

    private const FOR_WARDENS = ['peeps.view', 'peeps.view_all'];

    private const FOR_EVERYONE = ['peeps.view'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions', 'is_everyone']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('fire_safety.edit', $permissions, true) => self::ADDED,
                in_array('fire_safety.view', $permissions, true) => self::FOR_WARDENS,
                (bool) $tag->is_everyone => self::FOR_EVERYONE,
                default => [],
            };

            $merged = array_values(array_unique([...$permissions, ...$grant]));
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
