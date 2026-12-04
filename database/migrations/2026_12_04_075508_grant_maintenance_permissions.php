<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Everyone may look at the maintenance schedule (and whoever a task is
 * assigned to may mark it done). Planning it goes to the tags that manage people.
 */
return new class extends Migration
{
    private const ADDED = ['maintenance.view', 'maintenance.create', 'maintenance.edit', 'maintenance.delete'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions', 'is_everyone']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];
            $isAdmin = in_array('people.edit', $permissions, true);

            $grant = match (true) {
                $isAdmin => self::ADDED,
                (bool) $tag->is_everyone => ['maintenance.view'],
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
