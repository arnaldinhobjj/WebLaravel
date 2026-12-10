<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Whoever books goods in or runs suppliers sends goods back; purchase
 * order approvers can follow the returns.
 */
return new class extends Migration
{
    private const ADDED = ['supplier_returns.view', 'supplier_returns.create', 'supplier_returns.edit'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                (bool) array_intersect(['stock.adjust', 'suppliers.edit'], $permissions) => self::ADDED,
                in_array('purchase_orders.approve', $permissions, true) => ['supplier_returns.view'],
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
