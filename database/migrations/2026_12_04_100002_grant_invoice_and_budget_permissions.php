<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Invoices and budgets go to the tags that manage people; Everyone gets nothing.
 */
return new class extends Migration
{
    private const ADDED = ['invoices.view', 'invoices.create', 'invoices.edit', 'invoices.delete', 'invoices.approve', 'budgets.view', 'budgets.edit'];

    private const FOR_EVERYONE = [];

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
