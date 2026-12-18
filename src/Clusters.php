<?php
namespace PassGo;

/**
 * Themes ("clusters") that group the service categories. Each theme has its own colour (css classes cl-<key>
 * in app.css). The recycling theme ('green') is a soft turquoise. A category with no theme uses a neutral colour.
 */
class Clusters
{
    /** key => label, in the order they are shown */
    const ALL = [
        'identity' => 'Identity & home',
        'money'    => 'Money & work',
        'mobility' => 'Getting around',
        'care'     => 'Health & family',
        'green'    => 'Recycling & environment',
    ];

    /** One short line under each theme on the services page. */
    const BLURB = [
        'identity' => 'Cards, passports, certificates and where you live',
        'money'    => 'Taxes, social security and working for yourself',
        'mobility' => 'Driving licences, vehicles and exams',
        'care'     => 'Health, children and school',
        'green'    => 'Containers, waste and the environment',
    ];

    public static function blurb(?string $key): string
    {
        return self::isValid($key) ? self::BLURB[$key] : '';
    }

    public static function isValid($key): bool
    {
        return is_string($key) && isset(self::ALL[$key]);
    }

    public static function label(?string $key): string
    {
        return self::isValid($key) ? self::ALL[$key] : '';
    }

    /** CSS class of a theme; an unknown or missing theme gets the neutral one. */
    public static function cssClass(?string $key): string
    {
        return self::isValid($key) ? 'cl-' . $key : 'cl-none';
    }

    /**
     * Categories grouped by theme, in the order of ALL. Themes with no category are left out; categories
     * with an unknown theme go to a last group with no label.
     *
     * @return array<string, array{label: string, categories: array}>
     */
    public static function group(array $categories): array
    {
        $groups = [];
        foreach (self::ALL as $key => $label) {
            $groups[$key] = ['label' => $label, 'categories' => []];
        }
        $groups['none'] = ['label' => 'Other', 'categories' => []];
        foreach ($categories as $c) {
            $key = self::isValid($c['cluster'] ?? null) ? $c['cluster'] : 'none';
            $groups[$key]['categories'][] = $c;
        }
        return array_filter($groups, function ($g) {
            return $g['categories'] !== [];
        });
    }
}
