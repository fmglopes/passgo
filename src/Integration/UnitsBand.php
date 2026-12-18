<?php
namespace PassGo\Integration;

/** Approximate quantity of containers for a drop-off ticket. Bands, because it is only an estimate. */
class UnitsBand
{
    const LABELS = [
        '0-50'    => 'Up to 50',
        '50-200'  => '50 to 200',
        '200-500' => '200 to 500',
        '500+'    => 'More than 500',
    ];

    public static function isValid($band): bool
    {
        return is_string($band) && isset(self::LABELS[$band]);
    }

    public static function label(?string $band): string
    {
        return $band !== null && isset(self::LABELS[$band]) ? self::LABELS[$band] : '';
    }
}
