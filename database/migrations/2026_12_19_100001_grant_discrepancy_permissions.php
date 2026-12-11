<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Whoever books goods in or runs suppliers records and settles delivery
 * discrepancies; whoever handles shipments can record them.
 */
return new class extends Migration
{
    private const ADDED = ['discrepancies.view', 'discrepancies.create', 'discrepancies.edit'];

    private const RECORD = ['discrepancies.view', 'discrepancies.create'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions', 'is_everyone']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                (bool) array_intersect(['stock.adjust', 'suppliers.edit'], $permissions) => self::ADDED,
                (bool) array_intersect(['shipments.create', 'shipments.edit', 'docks.edit'], $permissions) => self::RECORD,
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
