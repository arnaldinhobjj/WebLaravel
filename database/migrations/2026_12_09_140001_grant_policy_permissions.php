<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Everyone reads and confirms policies; the tags that manage people write them.
 */
return new class extends Migration
{
    private const ADDED = ['policies.view', 'policies.create', 'policies.edit', 'policies.delete'];

    private const FOR_EVERYONE = ['policies.view'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions', 'is_everyone']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('people.edit', $permissions, true) => self::ADDED,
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
