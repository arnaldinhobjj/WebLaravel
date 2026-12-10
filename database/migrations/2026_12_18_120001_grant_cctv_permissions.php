<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CCTV footage is personal data, so nobody can ask for it by default. The
 * tags that plan patrol routes decide and release footage; the tags that
 * see every incident can ask for it.
 */
return new class extends Migration
{
    private const ADDED = ['cctv.view', 'cctv.create', 'cctv.manage'];

    private const FOR_INVESTIGATORS = ['cctv.view', 'cctv.create'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('patrols.edit', $permissions, true) => self::ADDED,
                in_array('incidents.view_all', $permissions, true) => self::FOR_INVESTIGATORS,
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
