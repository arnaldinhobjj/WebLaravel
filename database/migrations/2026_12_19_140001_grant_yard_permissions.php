<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Whoever runs the docks or shipping keeps the yard; security, who man the
 * gate, check trailers in and out.
 */
return new class extends Migration
{
    private const ADDED = ['yard.view', 'yard.create', 'yard.edit'];

    private const FOR_SECURITY = ['yard.view', 'yard.create'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('docks.edit', $permissions, true), in_array('shipments.edit', $permissions, true) => self::ADDED,
                in_array('patrols.create', $permissions, true) => self::FOR_SECURITY,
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
