<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Everyone can see whether a truck is fit to use; warehouse staff who move
 * stock do the pre-use checks; the tags that look after the warehouses
 * keep the trucks and the operator licences.
 */
return new class extends Migration
{
    private const ADDED = ['forklifts.view', 'forklifts.check', 'forklifts.edit'];

    private const FOR_STOCK_MOVERS = ['forklifts.view', 'forklifts.check'];

    private const FOR_EVERYONE = ['forklifts.view'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions', 'is_everyone']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('stock.edit', $permissions, true) => self::ADDED,
                in_array('stock.adjust', $permissions, true) => self::FOR_STOCK_MOVERS,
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
