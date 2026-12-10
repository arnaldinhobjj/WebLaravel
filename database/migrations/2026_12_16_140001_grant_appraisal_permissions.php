<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Everyone can see their own one-to-ones and appraisals and hold them with
 * the people who report to them. HR (the tags that run onboarding) see
 * everyone's.
 */
return new class extends Migration
{
    private const ADDED = ['appraisals.view', 'appraisals.view_all', 'appraisals.edit'];

    private const FOR_EVERYONE = ['appraisals.view', 'appraisals.edit'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions', 'is_everyone']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];

            $grant = match (true) {
                in_array('onboarding.edit', $permissions, true) => self::ADDED,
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
