<?php

namespace App\Support;

use App\Services\Workspace;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The menu's sections (Operations, Security, Finance…) are the areas people
 * choose bell, bell and email, or off for. A bell item belongs to the section
 * whose page its link opens.
 */
class BellAreas
{
    public const CHOICES = ['bell' => 'Bell', 'email' => 'Bell + email', 'off' => 'Off'];

    public const OTHER = 'other';

    /** Alerts about someone's safety arrive whatever the setting. */
    public const ALWAYS_ON = ['lone-working', 'roll-call'];

    /** @var array<string, string>|null first path segment => area key */
    private static ?array $segments = null;

    /**
     * @return array<string, string> area key => label, in menu order
     */
    public static function all(): array
    {
        $areas = [];
        foreach (Workspace::NAVIGATION as $section) {
            if (self::segmentsOf($section) !== []) {
                $areas[Str::slug($section['label'])] = $section['label'];
            }
        }

        return $areas + [self::OTHER => 'Other'];
    }

    /**
     * The area a link inside Fort Vale belongs to, e.g. "/contracts/3" → "finance".
     */
    public static function forUrl(string $url): string
    {
        return self::segmentMap()[self::firstSegment($url)] ?? self::OTHER;
    }

    public static function isAlwaysOn(string $url): bool
    {
        return in_array(self::firstSegment($url), self::ALWAYS_ON, true);
    }

    private static function firstSegment(string $url): string
    {
        return Str::before(trim((string) parse_url($url, PHP_URL_PATH), '/'), '/');
    }

    /**
     * @return array<string, string>
     */
    private static function segmentMap(): array
    {
        if (self::$segments === null) {
            self::$segments = [];
            foreach (Workspace::NAVIGATION as $section) {
                foreach (self::segmentsOf($section) as $segment) {
                    self::$segments[$segment] ??= Str::slug($section['label']);
                }
            }
        }

        return self::$segments;
    }

    /**
     * @param  array{label: string, items: list<mixed>}  $section
     * @return list<string>
     */
    private static function segmentsOf(array $section): array
    {
        $segments = [];
        foreach ($section['items'] as $item) {
            $route = is_array($item) && isset($item['route']) ? Route::getRoutes()->getByName($item['route']) : null;
            $segment = $route ? Str::before($route->uri(), '/') : '';
            if ($segment !== '' && ! str_starts_with($segment, '{')) {
                $segments[] = $segment;
            }
        }

        return array_values(array_unique($segments));
    }
}
