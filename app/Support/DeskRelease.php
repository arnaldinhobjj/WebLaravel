<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Support\Carbon;

/**
 * The time of day by which people must check in to the desk they booked;
 * after it, desks nobody checked in to are freed for others. No time, no release.
 */
class DeskRelease
{
    private const KEY = 'desks.release_at';

    /** The times a desk manager can choose. */
    public const TIMES = ['09:30', '10:00', '10:30', '11:00', '11:30', '12:00'];

    public static function time(): ?string
    {
        $time = AppSetting::get(self::KEY);

        return in_array($time, self::TIMES, true) ? $time : null;
    }

    public static function save(?string $time): void
    {
        AppSetting::put(self::KEY, in_array($time, self::TIMES, true) ? $time : '');
    }

    /**
     * Today's release moment, or null when release is off.
     */
    public static function todayAt(): ?Carbon
    {
        $time = self::time();

        return $time === null ? null : today()->setTimeFromTimeString($time);
    }
}
