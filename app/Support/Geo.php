<?php

namespace App\Support;

/**
 * Straight-line geography on plain coordinates. No map service is involved.
 */
final class Geo
{
    private const EARTH_RADIUS_KM = 6371.0;

    private const KM_PER_DEGREE = 111.045;

    /**
     * (0, 0) is what a device or form sends when it has no position, so it is not a location.
     */
    public static function isValid(mixed $lat, mixed $lng): bool
    {
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }

        $lat = (float) $lat;
        $lng = (float) $lng;

        return abs($lat) <= 90 && abs($lng) <= 180 && (abs($lat) > 0.0001 || abs($lng) > 0.0001);
    }

    public static function distanceKm(float $fromLat, float $fromLng, float $toLat, float $toLng): float
    {
        $dLat = deg2rad($toLat - $fromLat);
        $dLng = deg2rad($toLng - $fromLng);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * asin(min(1.0, sqrt($a)));
    }

    /**
     * Square that fully contains the circle, used to narrow an indexed query before Haversine.
     *
     * @return array{min_lat: float, max_lat: float, min_lng: float, max_lng: float}
     */
    public static function boundingBox(float $lat, float $lng, float $radiusKm): array
    {
        $dLat = $radiusKm / self::KM_PER_DEGREE;
        $dLng = $radiusKm / (self::KM_PER_DEGREE * max(0.01, cos(deg2rad($lat))));

        return [
            'min_lat' => $lat - $dLat,
            'max_lat' => $lat + $dLat,
            'min_lng' => $lng - $dLng,
            'max_lng' => $lng + $dLng,
        ];
    }
}
