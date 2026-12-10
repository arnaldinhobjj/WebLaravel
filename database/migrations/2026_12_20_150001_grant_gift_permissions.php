<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Everyone declares gifts and hospitality and sees their own; those who
 * approve expenses see everyone's and decide on the bigger ones.
 */
return new class extends Migration
{
    private const ADDED = ['gifts.view', 'gifts.create', 'gifts.manage'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions', 'is_everyone']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('expenses.approve', $permissions, true) => self::ADDED,
                (bool) $tag->is_everyone => ['gifts.view', 'gifts.create'],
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
