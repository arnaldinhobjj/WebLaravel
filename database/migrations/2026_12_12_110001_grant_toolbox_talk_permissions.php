<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Everyone can see the toolbox talks; the tags that record training also
 * record the talks.
 */
return new class extends Migration
{
    private const ADDED = ['toolbox_talks.view', 'toolbox_talks.create', 'toolbox_talks.edit'];

    private const FOR_EVERYONE = ['toolbox_talks.view'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions', 'is_everyone']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('training.create', $permissions, true), in_array('training.edit', $permissions, true) => self::ADDED,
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
