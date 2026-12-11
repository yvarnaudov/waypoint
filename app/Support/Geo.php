<?php

namespace App\Support;

class Geo
{
    private const EARTH_RADIUS_METERS = 6_371_000;

    /** Great-circle distance between two points on Earth, in meters (haversine). */
    public static function distanceMeters(float $latA, float $lonA, float $latB, float $lonB): float
    {
        $dLat = deg2rad($latB - $latA);
        $dLon = deg2rad($lonB - $lonA);

        $a = sin($dLat / 2) ** 2 + cos(deg2rad($latA)) * cos(deg2rad($latB)) * sin($dLon / 2) ** 2;

        return 2 * self::EARTH_RADIUS_METERS * asin(min(1.0, sqrt($a)));
    }
}
