<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Support\Str;

/**
 * The reception tablet's secret link. Only a hash is kept, so the link is
 * shown once when made; making a new one stops the old one working.
 */
class VisitorKiosk
{
    private const KEY = 'visitors.kiosk_token';

    public static function makeToken(): string
    {
        $token = Str::random(48);
        AppSetting::put(self::KEY, hash('sha256', $token));

        return $token;
    }

    public static function forget(): void
    {
        AppSetting::query()->whereKey(self::KEY)->delete();
    }

    public static function isSetUp(): bool
    {
        return filled(AppSetting::get(self::KEY));
    }

    public static function accepts(string $token): bool
    {
        $saved = (string) AppSetting::get(self::KEY, '');

        return $saved !== '' && hash_equals($saved, hash('sha256', $token));
    }
}
