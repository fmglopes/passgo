<?php
require __DIR__ . '/../src/bootstrap.php';

use PassGo\Auth;
use PassGo\Csrf;
use PassGo\Database;
use PassGo\Flash;
use PassGo\Integration\PayoutMethod;
use PassGo\Integration\UnitsBand;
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

// Confirm the booking (US-09)
if (is_post()) {
    Csrf::check();
    $slotId = input_int('slot_id', 'POST');
    if ($slotId === null) {
        Flash::add('error', 'Please choose a time slot first.');
        redirect('book.php?service=' . (int) $service['id']);
    }
    $band = input_str('units_band', 'POST');
    $payout = input_str('payout_method', 'POST');
    try {
        $appointmentId = (new BookingService($pdo))->book((int) $user['id'], (int) $service['id'], $slotId, $band !== '' ? $band : null, $payout !== '' ? $payout : null);
    } catch (BookingException $e) {
        Flash::add('error', $e->getMessage());
        redirect('book.php?service=' . (int) $service['id']);
    }
    Flash::add('success', 'Your ticket is booked.');
    redirect('appointment.php?id=' . $appointmentId);
}

// Show the available slots (US-08), grouped by day
$days = [];
if ($service['requires_appointment']) {
    foreach ((new SlotRepository($pdo))->availableFor((int) $service['id']) as $slot) {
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
<p class="lead"><?= e($service['institution_name']) ?> · <?= e($service['city']) ?></p>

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

    <?php if (!$days): ?>
        <div class="empty-state">
            <h2>No time slots available</h2>
            <p>There are no free slots in the next 14 days. Please try again later.</p>
        </div>
    <?php else: ?>
        <form method="post" action="<?= e(url('book.php')) ?>" class="booking">
            <?= Csrf::field() ?>
            <input type="hidden" name="service" value="<?= (int) $service['id'] ?>">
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
                    <?php if (!empty($service['retailer'])): ?>
                        <p class="hint">This point is at <?= e(PayoutMethod::retailerLabel($service['retailer'])) ?>, so you can also take a voucher or credit on the loyalty card.</p>
                    <?php else: ?>
                        <p class="hint">This point is not inside a supermarket, so the options are cash or bank transfer.</p>
                    <?php endif; ?>
                    <?php foreach (PayoutMethod::allowedFor($service['retailer'] ?? null) as $method): ?>
                        <label class="choice"><input type="radio" name="payout_method" value="<?= e($method) ?>" required> <span><?= e(PayoutMethod::label($method, $service['retailer'] ?? null)) ?></span></label>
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
