<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Where a phone said it was when something was sent: forms marked
 * data-geo-form add latitude, longitude and accuracy (fortvale.js) when the
 * person's browser allows it. Everything here is optional.
 */
class Geo
{
    /** @var array<string, list<string>> */
    public const RULES = [
        'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
        'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        'accuracy' => ['nullable', 'numeric', 'min:0'],
    ];

    /**
     * The position sent with a request, ready to store, or nulls.
     *
     * @return array{latitude: float|null, longitude: float|null, accuracy_metres: int|null}
     */
    public static function fromRequest(Request $request): array
    {
        $data = $request->validate(self::RULES);
        $known = isset($data['latitude'], $data['longitude']);

        return [
            'latitude' => $known ? round((float) $data['latitude'], 6) : null,
            'longitude' => $known ? round((float) $data['longitude'], 6) : null,
            'accuracy_metres' => $known && isset($data['accuracy']) ? (int) min(round((float) $data['accuracy']), 100000) : null,
        ];
    }

    /**
     * A link to the position on a map.
     */
    public static function mapUrl(?float $latitude, ?float $longitude): ?string
    {
        if ($latitude === null || $longitude === null) {
            return null;
        }
        $lat = round($latitude, 6);
        $lon = round($longitude, 6);

        return "https://www.openstreetmap.org/?mlat={$lat}&mlon={$lon}#map=18/{$lat}/{$lon}";
    }
}
