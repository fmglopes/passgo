<?php
namespace PassGo\Integration;

/**
 * How full is an automatic deposit-return machine, and what should the user be told?
 * Pure logic (no network, no database) so it is easy to unit-test. See docs/TEST_PLAN_INTEGRATION.md, rule R2.
 *
 * Levels:  ok < warning < unknown < closed < full < unavailable   (also used to order the list)
 */
class CapacityRule
{
    /** From this fill level on, a visit without booking may not end in a delivery. */
    const WARNING_PERCENT = 80;
    /** From this fill level on the machine is treated as full. [To confirm with R/Volta] */
    const FULL_PERCENT = 95;

    /** @param array $point a validated point (see RVoltaClient) */
    public static function level(array $point): string
    {
        if ($point['status'] === 'unavailable') {
            return 'unavailable';
        }
        if ($point['status'] === 'closed') {
            return 'closed';
        }
        $fill = $point['fill_percent'];
        if ($point['status'] === 'full') {
            return 'full';
        }
        if ($fill === null) {
            return 'unknown';
        }
        if ($fill >= self::FULL_PERCENT) {
            return 'full';
        }
        if ($fill >= self::WARNING_PERCENT) {
            return 'warning';
        }
        return 'ok';
    }

    /** Position in the list: machines with space first, full and out-of-service ones last. */
    public static function rank(string $level): int
    {
        $order = ['ok' => 0, 'warning' => 1, 'unknown' => 2, 'closed' => 3, 'full' => 4, 'unavailable' => 5];
        return isset($order[$level]) ? $order[$level] : 9;
    }

    /** Short text to show next to a machine; '' when there is nothing to warn about. */
    public static function message(array $point): string
    {
        switch (self::level($point)) {
            case 'warning':
                return 'Almost full (' . (int) $point['fill_percent'] . '%). If you go without booking you may not be able to '
                     . 'return your containers. Try a machine with more space, or book a drop-off at a staffed point.';
            case 'full':
                return 'Full: please do not go now.';
            case 'unavailable':
                return 'Out of service.';
            case 'closed':
                return 'Closed now.';
            case 'unknown':
                return 'Level unknown.';
            default:
                return '';
        }
    }

    /** Sort machines: best level first, then nearest first. Returns a new array. */
    public static function sort(array $points): array
    {
        usort($points, function ($a, $b) {
            $ra = self::rank(self::level($a));
            $rb = self::rank(self::level($b));
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            $da = isset($a['distance_m']) ? $a['distance_m'] : PHP_INT_MAX;
            $db = isset($b['distance_m']) ? $b['distance_m'] : PHP_INT_MAX;
            return $da <=> $db;
        });
        return $points;
    }

    /** The nearest automatic machine that is comfortably below the warning level, or null. */
    public static function alternative(array $points): ?array
    {
        $best = null;
        foreach ($points as $p) {
            if (self::level($p) !== 'ok') {
                continue;
            }
            $d = isset($p['distance_m']) ? $p['distance_m'] : PHP_INT_MAX;
            if ($best === null || $d < (isset($best['distance_m']) ? $best['distance_m'] : PHP_INT_MAX)) {
                $best = $p;
            }
        }
        return $best;
    }
}
