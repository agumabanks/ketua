<?php
namespace App\Services;

class DiscoveryRadius
{
    public static function hasLocation($user): bool
    {
        return is_numeric($user->lattitude) && is_numeric($user->longitude)
            && abs((float)$user->lattitude) <= 90 && abs((float)$user->longitude) <= 180;
    }

    /** Use the same privacy-preserving coordinate cells for filtering and display. */
    public static function distance($a, $b): ?float
    {
        if (!self::hasLocation($a) || !self::hasLocation($b)) return null;
        $lat1 = deg2rad(round((float)$a->lattitude,1));
        $lat2 = deg2rad(round((float)$b->lattitude,1));
        $delta = deg2rad(round((float)$b->longitude,1)-round((float)$a->longitude,1));
        $h = sin(($lat2-$lat1)/2)**2 + cos($lat1)*cos($lat2)*sin($delta/2)**2;
        return 6371*2*asin(sqrt(min(1,max(0,$h))));
    }

    // Local discovery never silently expands the chosen radius. Passport is an
    // explicit country mode and is applied by the caller instead.
    public static function apply($query, $viewer, ?float $radius = null)
    {
        if (!self::hasLocation($viewer)) {
            return $query->whereRaw('1 = 0');
        }
        $radius = max(1, min(20000, $radius ?? (float) ($viewer->distance_preference ?: 25)));
        // Match the same coarse coordinate cells used by public distances.
        // Radius changes must not become a precise location probe.
        $lat = round((float) $viewer->lattitude, 1);
        $lon = round((float) $viewer->longitude, 1);
        $numeric = '^[+-]?([0-9]+([.][0-9]*)?|[.][0-9]+)([eE][+-]?[0-9]+)?$';
        return $query->whereRaw('lattitude REGEXP ? AND longitude REGEXP ?',[$numeric,$numeric])->whereNotNull('lattitude')->whereNotNull('longitude')
            ->where('lattitude', '!=', '')->where('longitude', '!=', '')
            ->whereRaw('CAST(lattitude AS DECIMAL(20,8)) BETWEEN -90 AND 90')->whereRaw('CAST(longitude AS DECIMAL(20,8)) BETWEEN -180 AND 180')
            ->whereRaw('6371 * 2 * ASIN(SQRT(LEAST(1, POWER(SIN(RADIANS(ROUND(lattitude,1) - ?) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS(ROUND(lattitude,1))) * POWER(SIN(RADIANS(ROUND(longitude,1) - ?) / 2), 2)))) <= CAST(? AS DECIMAL(20,6))', [$lat, $lat, $lon, $radius]);
    }
}
