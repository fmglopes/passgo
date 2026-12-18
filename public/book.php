<?php
require __DIR__ . '/../src/bootstrap.php';

use PassGo\Auth;
use PassGo\Csrf;
use PassGo\Database;
use PassGo\Flash;
use PassGo\Integration\PayoutMethod;
use PassGo\Integration\UnitsBand;
use PassGo\Repository\DropoffPointRepository;
use PassGo\Repository\ServiceRepository;
use PassGo\Repository\SlotRepository;
use PassGo\Service\BookingException;
use PassGo\Service\BookingService;
use PassGo\Service\ProgressService;

$user = Auth::requireLogin();
$pdo  = Database::pdo();

$serviceId = input_int('service', is_post() ? 'POST' : 'GET');
$service = $serviceId !== null ? (new ServiceRepository($pdo))->find($serviceId) : null;
if (!$service) {
    abort(404, 'We could not find that service.');
}

// The drop-off service has many staffed points: the person first chooses the point, then the time.
$isDropoff = $service['integration'] === 'rvolta_dropoff';
$pointsRepo = new DropoffPointRepository($pdo);

/** Address of this page for a service, optionally with a chosen point (kept when something goes wrong). */
function book_link(array $service, ?int $point = null): string
{
    return 'book.php?service=' . (int) $service['id'] . ($point !== null ? '&point=' . $point : '');
}

// Confirm the booking (US-09)
if (is_post()) {
    Csrf::check();
    $slotId = input_int('slot_id', 'POST');
    if ($slotId === null) {
        Flash::add('error', 'Please choose a time slot first.');
        redirect(book_link($service, input_int('point', 'POST')));
    }
    $band = input_str('units_band', 'POST');
    $payout = input_str('payout_method', 'POST');
    try {
        $appointmentId = (new BookingService($pdo))->book((int) $user['id'], (int) $service['id'], $slotId, $band !== '' ? $band : null, $payout !== '' ? $payout : null);
    } catch (BookingException $e) {
        Flash::add('error', $e->getMessage());
        redirect(book_link($service, input_int('point', 'POST')));
    }
    Flash::add('success', 'Your ticket is booked.');
    redirect('appointment.php?id=' . $appointmentId);
}

// Drop-off: which point? (a point id in the address, or the list to choose from)
$point = null;
$chooser = null;
$chain = '';
$lat = $lng = null;
if ($isDropoff) {
    $pointId = input_int('point');
    $point = $pointId !== null ? $pointsRepo->find($pointId) : null;
    if ($point === null) {
        $lat = input_coord('lat', 90);
        $lng = input_coord('lng', 180);
        if ($lat === null || $lng === null) {
            $lat = $lng = null;
        }
        $chain = input_str('chain');
        if (!in_array($chain, ['continente', 'pingo_doce', 'lidl', 'none'], true)) {
            $chain = '';
        }
        $page = input_int('page') ?? 1;
        $chooser = $pointsRepo->search(input_str('q'), $chain !== '' ? $chain : null, $lat, $lng, $page);
    }
}

// Show the available slots (US-08), grouped by day
$days = [];
if ($service['requires_appointment'] && (!$isDropoff || $point !== null)) {
    $slotList = $isDropoff
        ? (new SlotRepository($pdo))->availableForInstitution((int) $point['institution_id'])
        : (new SlotRepository($pdo))->availableFor((int) $service['id']);
    foreach ($slotList as $slot) {
        $key = fmt_day_key($slot['starts_at']);
        if (!isset($days[$key])) {
            $days[$key] = ['label' => to_datetime($slot['starts_at'])->format('l j F'), 'slots' => [], 'free' => 0];
        }
        $free = (int) $slot['capacity'] - (int) $slot['taken'];
        $slot['free'] = $free;
        $days[$key]['slots'][] = $slot;
        if ($free > 0) {
            $days[$key]['free']++;
        }
    }
}
$docs = (new ProgressService($pdo))->documentProgress((int) $user['id'], (int) $service['id']);

page_header('Book: ' . $service['name'], ['active' => 'appointments', 'back' => 'service.php?id=' . (int) $service['id'], 'heading' => 'Book a ticket']);
?>
<h1><?= e($service['name']) ?></h1>
<?php if ($isDropoff): ?>
    <p class="lead"><?= $point ? e($point['name']) . ' · ' . e($point['city']) : 'Choose where you want to hand in your containers.' ?></p>
<?php else: ?>
    <p class="lead"><?= e($service['institution_name']) ?> · <?= e($service['city']) ?></p>
<?php endif; ?>

<?php if (!$service['requires_appointment']): ?>
    <div class="empty-state">
        <h2>No appointment needed</h2>
        <p>You can simply walk in during opening hours: <?= e($service['opening_hours']) ?>.</p>
        <a class="btn btn-secondary" href="<?= e(url('service.php?id=' . (int) $service['id'])) ?>">Back to the service</a>
    </div>
<?php else: ?>
    <?php if ($docs['required_total'] > 0): ?>
        <div class="callout <?= $docs['all_ready'] ? 'callout-ok' : '' ?>">
            <p><?= icon($docs['all_ready'] ? 'check' : 'file', 18) ?>
                <span><strong><?= (int) $docs['required_ready'] ?> of <?= (int) $docs['required_total'] ?></strong> required documents ready.</span></p>
            <?php if (!$docs['all_ready']): ?>
                <a class="btn btn-secondary btn-sm" href="<?= e(url('service.php?id=' . (int) $service['id'] . '#documents')) ?>">Check my documents</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($chooser !== null): ?>
        <?php
        $q = input_str('q');
        $link = function (array $change) use ($service, $q, $chain, $lat, $lng) {
            $state = array_merge(['q' => $q, 'chain' => $chain, 'lat' => $lat, 'lng' => $lng], $change);
            $params = ['service' => (int) $service['id']] + array_filter($state, function ($v) { return $v !== null && $v !== ''; });
            return url('book.php') . '?' . http_build_query($params);
        };
        ?>
        <section aria-labelledby="point-h">
            <h2 id="point-h">Choose a staffed point</h2>
            <form class="search" action="<?= e(url('book.php')) ?>" method="get" role="search" id="point-search">
                <input type="hidden" name="service" value="<?= (int) $service['id'] ?>">
                <input type="hidden" name="lat" id="geo-lat" value="<?= $lat !== null ? e((string) $lat) : '' ?>">
                <input type="hidden" name="lng" id="geo-lng" value="<?= $lng !== null ? e((string) $lng) : '' ?>">
                <?php if ($chain !== ''): ?><input type="hidden" name="chain" value="<?= e($chain) ?>"><?php endif; ?>
                <label class="sr-only" for="pq">Search staffed points by name or town</label>
                <?= icon('search', 22) ?>
                <input id="pq" name="q" type="search" value="<?= e($q) ?>" placeholder="Name or town, e.g. Gaia" autocomplete="off">
                <button class="btn btn-primary btn-sm" type="submit">Search</button>
            </form>

            <div class="seg" role="group" aria-label="Supermarket">
                <?php foreach (['' => 'All points', 'continente' => 'Continente', 'pingo_doce' => 'Pingo Doce', 'lidl' => 'Lidl', 'none' => 'Other'] as $value => $label): ?>
                    <a class="seg-item<?= $chain === $value ? ' is-active' : '' ?>" href="<?= e($link(['chain' => $value, 'page' => ''])) ?>"<?= $chain === $value ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>

            <p class="result-count" role="status">
                <?= (int) $chooser['total'] ?> <?= $chooser['total'] === 1 ? 'point' : 'points' ?> ·
                <?= $lat !== null ? 'nearest first' : 'A to Z' ?>
                <button type="button" class="linklike" id="use-location" hidden><?= icon('pin', 16) ?> Sort by distance from me</button>
                <?php if ($lat !== null): ?> · <a href="<?= e($link(['lat' => '', 'lng' => '', 'page' => ''])) ?>">Sort A to Z</a><?php endif; ?>
            </p>

            <?php if (!$chooser['rows']): ?>
                <div class="empty-state">
                    <h2>No points found</h2>
                    <p>Try another name or town, or choose “All points”.</p>
                    <a class="btn btn-secondary" href="<?= e(url('book.php?service=' . (int) $service['id'])) ?>">Show all points</a>
                </div>
            <?php else: ?>
                <ul class="point-list">
                    <?php foreach ($chooser['rows'] as $p): ?>
                        <?php $free = (int) $p['free_places']; ?>
                        <li class="point">
                            <div class="point-main">
                                <h3 class="point-name"><?= e($p['name']) ?></h3>
                                <p class="point-sub"><?= e($p['address']) ?>, <?= e($p['city']) ?><?= $p['distance_m'] !== null ? ' · ' . e(fmt_distance($p['distance_m'])) . ' away' : '' ?></p>
                                <p class="badges">
                                    <?= !empty($p['retailer']) ? badge(PayoutMethod::retailerLabel($p['retailer']), 'live') : badge('Municipal point', 'muted') ?>
                                    <?= $free > 0 ? badge($free . ' free ' . ($free === 1 ? 'place' : 'places') . ' this week', 'ok') : badge('No free places this week', 'muted') ?>
                                </p>
                            </div>
                            <a class="btn btn-secondary btn-sm" href="<?= e(url(book_link($service, (int) $p['institution_id']))) ?>">Choose<span class="sr-only"> <?= e($p['name']) ?></span></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($chooser['pages'] > 1): ?>
                    <nav class="pager" aria-label="Pages of points">
                        <?php if ($chooser['page'] > 1): ?><a class="btn btn-secondary btn-sm" href="<?= e($link(['page' => $chooser['page'] - 1])) ?>">Previous</a><?php endif; ?>
                        <span>Page <?= (int) $chooser['page'] ?> of <?= (int) $chooser['pages'] ?></span>
                        <?php if ($chooser['page'] < $chooser['pages']): ?><a class="btn btn-secondary btn-sm" href="<?= e($link(['page' => $chooser['page'] + 1])) ?>">Next</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php elseif (!$days): ?>
        <?php if ($isDropoff): ?>
            <p class="point-chosen"><?= icon('pin', 18) ?> <span><strong><?= e($point['name']) ?></strong>, <?= e($point['address']) ?>, <?= e($point['city']) ?> · <a href="<?= e(url('book.php?service=' . (int) $service['id'])) ?>">Change point</a></span></p>
        <?php endif; ?>
        <div class="empty-state">
            <h2>No time slots available</h2>
            <p>There are no free slots in the next 14 days. Please try again later.</p>
        </div>
    <?php else: ?>
        <form method="post" action="<?= e(url('book.php')) ?>" class="booking">
            <?= Csrf::field() ?>
            <input type="hidden" name="service" value="<?= (int) $service['id'] ?>">
            <?php if ($isDropoff): ?>
                <input type="hidden" name="point" value="<?= (int) $point['institution_id'] ?>">
                <p class="point-chosen"><?= icon('pin', 18) ?> <span><strong><?= e($point['name']) ?></strong>, <?= e($point['address']) ?>, <?= e($point['city']) ?> · <a href="<?= e(url('book.php?service=' . (int) $service['id'])) ?>">Change point</a></span></p>
            <?php endif; ?>
            <fieldset>
                <legend>Choose a day and time</legend>
                <?php $first = true; foreach ($days as $day): ?>
                    <details class="day"<?= $first ? ' open' : '' ?>>
                        <summary>
                            <span class="day-name"><?= e($day['label']) ?></span>
                            <span class="day-free"><?= $day['free'] > 0 ? (int) $day['free'] . ' times available' : 'Full' ?></span>
                        </summary>
                        <div class="slot-grid">
                            <?php foreach ($day['slots'] as $slot): ?>
                                <?php $full = $slot['free'] <= 0; ?>
                                <label class="slot<?= $full ? ' is-full' : '' ?>">
                                    <input type="radio" name="slot_id" value="<?= (int) $slot['id'] ?>"<?= $full ? ' disabled' : '' ?>>
                                    <span><?= e(fmt_time($slot['starts_at'])) ?><?= $full ? '<small>Full</small>' : '' ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php $first = false; endforeach; ?>
            </fieldset>
            <?php if ($service['integration'] === 'rvolta_dropoff'): ?>
                <fieldset class="units">
                    <legend>Roughly how many containers will you bring?</legend>
                    <p class="hint">It does not have to be exact. It only helps the point to prepare.</p>
                    <?php foreach (UnitsBand::LABELS as $value => $label): ?>
                        <label class="choice"><input type="radio" name="units_band" value="<?= e($value) ?>" required> <span><?= e($label) ?></span></label>
                    <?php endforeach; ?>
                </fieldset>
                <fieldset class="units">
                    <legend>How do you want to be paid?</legend>
                    <?php if (!empty($point['retailer'])): ?>
                        <p class="hint">This point is at <?= e(PayoutMethod::retailerLabel($point['retailer'])) ?>, so you can also take a voucher or credit on the loyalty card.</p>
                    <?php else: ?>
                        <p class="hint">This point is not inside a supermarket, so the options are cash or bank transfer.</p>
                    <?php endif; ?>
                    <?php foreach (PayoutMethod::allowedFor($point['retailer'] ?? null) as $method): ?>
                        <label class="choice"><input type="radio" name="payout_method" value="<?= e($method) ?>" required> <span><?= e(PayoutMethod::label($method, $point['retailer'] ?? null)) ?></span></label>
                    <?php endforeach; ?>
                    <p class="hint">Payment details are given at the desk. PASS GO does not store bank data.</p>
                </fieldset>
            <?php endif; ?>
            <div class="actions">
                <button class="btn btn-primary" type="submit"><?= icon('ticket', 18) ?> Confirm booking</button>
            </div>
        </form>
    <?php endif; ?>
<?php endif; ?>
<?php page_footer();
