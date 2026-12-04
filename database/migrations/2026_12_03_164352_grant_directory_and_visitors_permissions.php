<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The people directory is open to everyone. The visitor log goes to the tags
 * that manage people, like other team-wide settings; give it to reception or
 * security with their own tag.
 */
return new class extends Migration
{
    private const ADDED = ['directory.view', 'visitors.view', 'visitors.create', 'visitors.edit', 'visitors.delete'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions', 'is_everyone']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];
            $isAdmin = in_array('people.edit', $permissions, true);

            $grant = match (true) {
                $isAdmin => self::ADDED,
                (bool) $tag->is_everyone => ['directory.view'],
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
