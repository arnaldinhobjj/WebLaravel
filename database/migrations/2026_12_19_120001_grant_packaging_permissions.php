<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Whoever books goods in or runs the docks keeps the packaging balances;
 * whoever handles shipments records what comes and goes.
 */
return new class extends Migration
{
    private const ADDED = ['packaging.view', 'packaging.create', 'packaging.edit'];

    private const RECORD = ['packaging.view', 'packaging.create'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                (bool) array_intersect(['stock.adjust', 'docks.edit'], $permissions) => self::ADDED,
                (bool) array_intersect(['shipments.create', 'shipments.edit'], $permissions) => self::RECORD,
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
