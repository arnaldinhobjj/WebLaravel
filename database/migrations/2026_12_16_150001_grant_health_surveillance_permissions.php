<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Health surveillance outcomes are confidential: only HR (the tags that
 * run onboarding) see and record them. Nobody else gets them by default.
 */
return new class extends Migration
{
    private const ADDED = ['health_surveillance.view', 'health_surveillance.edit'];

    public function up(): void
    {
        foreach (DB::table('tags')->get(['id', 'permissions']) as $tag) {
            $permissions = json_decode($tag->permissions, true) ?: [];
            if (! in_array('onboarding.edit', $permissions, true)) {
                continue;
            }

            $merged = array_values(array_unique([...$permissions, ...self::ADDED]));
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
