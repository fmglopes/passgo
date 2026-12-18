<?php
// HTML for the R/Volta integration (nearest deposit-return machines). Every dynamic value goes through e().

use PassGo\Integration\CapacityRule;

/** "480 m" or "1.2 km". */
function fmt_distance($metres): string
{
    if ($metres === null) {
        return '';
    }
    return $metres < 1000 ? (int) $metres . ' m' : number_format($metres / 1000, 1) . ' km';
}

/** "just now", "5 min ago", "2 h ago". */
function ago_text(int $seconds): string
{
    if ($seconds < 60) {
        return 'just now';
    }
    return $seconds < 3600 ? (int) floor($seconds / 60) . ' min ago' : (int) floor($seconds / 3600) . ' h ago';
}

/** Label and badge colour for each level of CapacityRule. */
function machine_level_badge(string $level): string
{
    $map = [
        'ok'          => ['Space available', 'ok', 'check'],
        'warning'     => ['Almost full', 'warn', 'info'],
        'full'        => ['Full', 'danger', 'x'],
        'unavailable' => ['Out of service', 'muted', ''],
        'closed'      => ['Closed now', 'muted', ''],
        'unknown'     => ['Level unknown', 'muted', ''],
    ];
    $m = isset($map[$level]) ? $map[$level] : ['', '', ''];
    return badge($m[0], $m[1], $m[2]);
}

/** One machine in the list. */
function machine_item(array $p, bool $stale): string
{
    $level = CapacityRule::level($p);
    $fill = $p['fill_percent'];
    $h = '<li class="machine machine-' . e($level) . '">';
    $h .= '<div class="machine-head"><div>';
    $h .= '<p class="machine-name">' . e($p['name']) . '</p>';
    $sub = array_filter([$p['address'], fmt_distance($p['distance_m'])], function ($s) { return $s !== ''; });
    if ($sub) {
        $h .= '<p class="machine-sub">' . e(implode(' · ', $sub)) . '</p>';
    }
    $h .= '</div>' . machine_level_badge($level) . '</div>';
    if ($fill !== null && $level !== 'unavailable') {
        $h .= '<div class="meter" role="img" aria-label="' . (int) $fill . ' percent full"><span style="width:' . (int) $fill . '%"></span></div>';
        $upd = $p['updated_at'] !== null ? ' · updated ' . ago_text(max(0, time() - (int) $p['updated_at'])) : '';
        $h .= '<p class="machine-fill"><strong>' . (int) $fill . '% full</strong>' . e($upd) . '</p>';
    }
    $msg = CapacityRule::message($p);
    if ($msg !== '' && !in_array($level, ['unknown', 'unavailable', 'closed'], true)) { // those two are already clear from the badge
        $h .= '<p class="machine-note">' . e($msg) . ($stale && $level === 'warning' ? ' This level may have changed.' : '') . '</p>';
    }
    return $h . '</li>';
}

/**
 * The "Nearest machines" panel on the find-a-machine service page.
 * @param array $res        result of RVoltaClient::points()
 * @param array $dropoffs   bookable drop-off services (id, name) to offer as an alternative
 */
function rvolta_machines_panel(array $res, array $dropoffs): string
{
    $h = '<section class="panel" id="machines" aria-labelledby="machines-h"><h2 id="machines-h">Nearest machines</h2>';

    if ($res['status'] === 'unavailable') {
        $h .= '<div class="callout" role="status"><p>' . icon('info', 18) . '<span>Live machine data is unavailable right now. '
            . 'Please try again in a moment' . ($dropoffs ? ', or book a drop-off at a staffed point below' : '') . '.</span></p></div>';
    } else {
        $stale = $res['status'] === 'stale';
        if ($stale) {
            $h .= '<div class="callout" role="status"><p>' . icon('info', 18) . '<span>Live data is unavailable right now. '
                . 'Showing data from ' . e(ago_text((int) $res['age'])) . '; levels may have changed.</span></p></div>';
        }
        $points = $res['points'];
        if (!$points) {
            $h .= '<p>No machines found near here.</p>';
        } else {
            $points = CapacityRule::sort($points);
            $needsWarning = false;
            foreach ($points as $p) {
                if (in_array(CapacityRule::level($p), ['warning', 'full'], true)) {
                    $needsWarning = true;
                }
            }
            $h .= '<ul class="machine-list">';
            foreach ($points as $p) {
                $h .= machine_item($p, $stale);
            }
            $h .= '</ul>';
            if ($needsWarning) {
                $alt = CapacityRule::alternative($points);
                $h .= '<div class="callout machine-advice" role="note"><p>' . icon('info', 18) . '<span>';
                if ($alt !== null) {
                    $h .= 'A machine with more space: <strong>' . e($alt['name']) . '</strong>'
                        . ($alt['distance_m'] !== null ? ' (' . e(fmt_distance($alt['distance_m'])) . ')' : '')
                        . ', ' . (int) $alt['fill_percent'] . '% full.';
                } else {
                    $h .= 'No nearby machine has much space right now. Going without booking may not work.';
                }
                $h .= '</span></p></div>';
            }
        }
    }

    if ($dropoffs) {
        $h .= '<h3>Prefer to book?</h3><p>Staffed points receive larger quantities at a time you choose.</p><ul class="plain-list">';
        foreach ($dropoffs as $d) {
            $h .= '<li><a href="' . e(url('service.php?id=' . (int) $d['id'])) . '">' . e($d['name']) . '</a></li>';
        }
        $h .= '</ul>';
    }
    return $h . '</section>';
}

/** One optional line on a ticket: the nearest machine with space. Empty when there is nothing reliable to say. */
function rvolta_ticket_suggestion(array $res, string $institutionName): string
{
    if (!in_array($res['status'], ['live', 'cached'], true)) {
        return '';
    }
    $alt = CapacityRule::alternative($res['points']);
    if ($alt === null) {
        return '';
    }
    return '<section class="panel" aria-labelledby="bottles-h"><h2 id="bottles-h">Returning bottles?</h2>'
        . '<p class="detail">' . icon('pin', 18) . '<span>Nearest machine with space to ' . e($institutionName) . ': <strong>'
        . e($alt['name']) . '</strong>' . ($alt['distance_m'] !== null ? ' (' . e(fmt_distance($alt['distance_m'])) . ' away)' : '')
        . ', ' . (int) $alt['fill_percent'] . '% full.</span></p></section>';
}
