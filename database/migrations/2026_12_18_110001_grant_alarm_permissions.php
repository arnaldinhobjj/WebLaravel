<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alarm activations are for security: the tags that walk patrols record
 * them, and the tags that plan patrol routes also correct them.
 */
return new class extends Migration
{
    private const ADDED = ['alarms.view', 'alarms.create', 'alarms.edit'];

    private const FOR_PATROLLERS = ['alarms.view', 'alarms.create'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('patrols.edit', $permissions, true) => self::ADDED,
                in_array('patrols.create', $permissions, true) => self::FOR_PATROLLERS,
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
