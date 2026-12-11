<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reception signs contractors in and out like visitors; the tags that plan
 * patrol routes also correct the records.
 */
return new class extends Migration
{
    private const ADDED = ['contractors.view', 'contractors.create', 'contractors.edit'];

    private const FOR_RECEPTION = ['contractors.view', 'contractors.create'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('patrols.edit', $permissions, true) => self::ADDED,
                in_array('visitors.edit', $permissions, true) => self::FOR_RECEPTION,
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
