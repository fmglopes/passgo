<?php
require __DIR__ . '/../src/bootstrap.php';

use PassGo\Clusters;
use PassGo\Database;
use PassGo\Repository\ServiceRepository;

$repo = new ServiceRepository(Database::pdo());

$q   = input_str('q');
if (mb_strlen($q) > 100) {
    $q = mb_substr($q, 0, 100);
}
$cat = input_int('category');
$go  = input_str('go');
if (!in_array($go, ['documents', 'guide'], true)) {
    $go = '';
}
$booking = input_str('booking');
if (!in_array($booking, ['none', 'required'], true)) {
    $booking = '';
}
$cluster = input_str('cluster');
if (!Clusters::isValid($cluster) || $cat !== null) {
    $cluster = ''; // a chosen category already belongs to one theme
}

$categories = $repo->categories();
$groups = Clusters::group($categories);
$results = $repo->search($q, $cat, $booking !== '' ? $booking : null, $cluster !== '' ? $cluster : null);

// Where each card leads depends on what the user came to do.
function service_target(int $id, string $go): string
{
    if ($go === 'documents') {
        return url('service.php?id=' . $id . '#documents');
    }
    if ($go === 'guide') {
        return url('guide.php?id=' . $id);
    }
    return url('service.php?id=' . $id);
}

// Every link keeps the current search, theme, booking filter and "what I came to do"; only $change differs.
function services_link(array $change = []): string
{
    global $q, $cat, $cluster, $booking, $go;
    $state = ['q' => $q, 'category' => $cat, 'cluster' => $cluster, 'booking' => $booking, 'go' => $go];
    $state = array_merge($state, $change);
    if (array_key_exists('category', $change) && $change['category'] !== null) {
        $state['cluster'] = ''; // choosing a category replaces the theme filter
    }
    $params = array_filter($state, function ($v) {
        return $v !== null && $v !== '';
    });
    return url('services.php') . ($params ? '?' . http_build_query($params) : '');
}

$hint = [
    'documents' => 'Choose a service to see which documents you need.',
    'guide'     => 'Choose a service to open its step-by-step guide.',
][$go] ?? '';

$filtering = $q !== '' || $cat !== null || $cluster !== '' || $booking !== '';

page_header('Services', ['active' => 'search']);
?>
<h1>Public services</h1>
<?php if ($hint !== ''): ?>
    <p class="lead"><?= e($hint) ?></p>
<?php endif; ?>

<form class="search" action="<?= e(url('services.php')) ?>" method="get" role="search">
    <label class="sr-only" for="q">Search services</label>
    <?= icon('search', 22) ?>
    <input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="Search, e.g. passport" autocomplete="off">
    <?php if ($cat !== null): ?><input type="hidden" name="category" value="<?= (int) $cat ?>"><?php endif; ?>
    <?php if ($cluster !== ''): ?><input type="hidden" name="cluster" value="<?= e($cluster) ?>"><?php endif; ?>
    <?php if ($booking !== ''): ?><input type="hidden" name="booking" value="<?= e($booking) ?>"><?php endif; ?>
    <?php if ($go !== ''): ?><input type="hidden" name="go" value="<?= e($go) ?>"><?php endif; ?>
    <button class="btn btn-primary btn-sm" type="submit">Search</button>
</form>

<nav class="themes" aria-label="Categories, grouped by theme">
    <a class="chip chip-all<?= ($cat === null && $cluster === '') ? ' is-active' : '' ?>" href="<?= e(services_link(['category' => null, 'cluster' => ''])) ?>"<?= ($cat === null && $cluster === '') ? ' aria-current="true"' : '' ?>>All</a>
    <?php foreach ($groups as $key => $group): ?>
        <?php $themeActive = $cluster === $key; ?>
        <div class="theme <?= e(Clusters::cssClass($key)) ?>" role="group" aria-label="<?= e($group['label']) ?>">
            <?php if ($key !== 'none'): ?>
                <a class="theme-label<?= $themeActive ? ' is-active' : '' ?>" href="<?= e(services_link(['category' => null, 'cluster' => $key])) ?>"<?= $themeActive ? ' aria-current="true"' : '' ?>><span class="dot" aria-hidden="true"></span><?= e($group['label']) ?></a>
            <?php endif; ?>
            <div class="theme-chips">
                <?php foreach ($group['categories'] as $c): ?>
                    <?php $isActive = $cat === (int) $c['id']; ?>
                    <a class="chip<?= $isActive ? ' is-active' : '' ?>" href="<?= e(services_link(['category' => (int) $c['id']])) ?>"<?= $isActive ? ' aria-current="true"' : '' ?>><?= e($c['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</nav>

<div class="seg" role="group" aria-label="Booking">
    <?php foreach (['' => 'Any', 'required' => 'Needs a booking', 'none' => 'No booking needed'] as $value => $label): ?>
        <a class="seg-item<?= $booking === $value ? ' is-active' : '' ?>" href="<?= e(services_link(['booking' => $value])) ?>"<?= $booking === $value ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<p class="result-count" role="status">
    <?= count($results) ?> <?= count($results) === 1 ? 'service' : 'services' ?> found<?= $q !== '' ? ' for “' . e($q) . '”' : '' ?>
    <?php if ($filtering): ?> · <a href="<?= e(services_link(['q' => '', 'category' => null, 'cluster' => '', 'booking' => ''])) ?>">Clear filters</a><?php endif; ?>
</p>

<?php if (!$results): ?>
    <div class="empty-state">
        <h2>No services found</h2>
        <p>Try a different word, or remove the filters.</p>
        <a class="btn btn-secondary" href="<?= e(url('services.php')) ?>">Show all services</a>
    </div>
<?php else: ?>
    <div class="list list-grid">
        <?php foreach ($results as $s): ?>
            <?= service_card($s, service_target((int) $s['id'], $go)) ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php page_footer();
