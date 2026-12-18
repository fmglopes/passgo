<?php
// Integration tests: themes, the new categories and services (migration 003) and the new filters.

use PassGo\Clusters;
use PassGo\Repository\ServiceRepository;

section('Themes and new services (migration 003)');

function theme_names(string $cluster, ?string $booking = null): array
{
    $names = array_column((new ServiceRepository(test_pdo()))->search('', null, $booking, $cluster), 'name');
    sort($names);
    return $names;
}

test('every category belongs to a valid theme', function () {
    foreach ((new ServiceRepository(test_pdo()))->categories() as $c) {
        assertTrue(Clusters::isValid($c['cluster']), $c['name'] . ' has theme ' . var_export($c['cluster'], true));
    }
});

test('there are 10 categories, and the recycling ones are in the turquoise theme', function () {
    $cats = (new ServiceRepository(test_pdo()))->categories();
    assertSame(10, count($cats));
    $byName = array_column($cats, 'cluster', 'name');
    assertSame('green', $byName['Recycling & deposit']);
    assertSame('green', $byName['Waste & environment']);
    assertSame('identity', $byName['Identity & travel']);
});

test('the three R/Volta services stay together in "Recycling & deposit"', function () {
    $rows = (new ServiceRepository(test_pdo()))->search('', null, null, 'green');
    $rv = array_filter($rows, function ($r) { return $r['integration'] !== null; });
    assertSame(3, count($rv));
    foreach ($rv as $r) {
        assertSame('Recycling & deposit', $r['category_name']);
    }
});

test('the green theme lists the recycling and the waste services', function () {
    assertSame([
        'Drop off containers – Campanhã point', 'Drop off containers – Centro point', 'Find a deposit-return machine',
        'Report illegal dumping', 'Request bulky-waste collection',
    ], theme_names('green'));
});

test('the booking filter separates walk-in services from the ones that need a booking', function () {
    $repo = new ServiceRepository(test_pdo());
    $none = array_column($repo->search('', null, 'none'), 'name');
    $req = array_column($repo->search('', null, 'required'), 'name');
    assertSame(18, count($none) + count($req));
    assertTrue(in_array('Find a deposit-return machine', $none, true));
    assertTrue(in_array('Get your contribution statement', $none, true));
    assertTrue(in_array('Apply for a passport', $req, true));
    assertTrue(!in_array('Apply for a passport', $none, true));
    assertSame(array_values(array_intersect($none, $req)), [], 'no service is in both lists');
});

test('theme and booking filters can be combined, and an unknown booking value is ignored', function () {
    $repo = new ServiceRepository(test_pdo());
    $walkInGreen = array_column($repo->search('', null, 'none', 'green'), 'name');
    sort($walkInGreen);
    assertSame(['Find a deposit-return machine', 'Report illegal dumping', 'Request bulky-waste collection'], $walkInGreen);
    assertSame(18, count($repo->search('', null, 'maybe')));
});

test('a theme filter value is only used as a bound parameter (no SQL injection)', function () {
    $repo = new ServiceRepository(test_pdo());
    assertSame([], $repo->search('', null, null, "x' OR '1'='1"));
    assertSame(18, count($repo->search('')));
});

test('every service has a guide of at least 3 steps and a summary that fits its card', function () {
    $pdo = test_pdo();
    $rows = $pdo->query('SELECT s.id, s.name, length(s.summary) AS n, (SELECT count(*) FROM guide_steps g WHERE g.service_id = s.id) AS steps FROM services s')->fetchAll();
    assertSame(18, count($rows));
    foreach ($rows as $r) {
        assertTrue((int) $r['steps'] >= 3, $r['name'] . ' has ' . $r['steps'] . ' steps');
        assertTrue((int) $r['n'] <= 300);
    }
});

test('the new walk-in services cannot be booked and the new booking services can', function () {
    $pdo = test_pdo();
    $flags = $pdo->query("SELECT name, requires_appointment FROM services WHERE id BETWEEN 11 AND 18")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (['Get your contribution statement', 'Request a European Health Insurance Card', 'Request bulky-waste collection', 'Report illegal dumping'] as $n) {
        assertFalse((bool) $flags[$n], $n);
    }
    foreach (['Register a birth', 'Apply for child benefit', 'Start working as self-employed', 'Change the owner of a vehicle'] as $n) {
        assertTrue((bool) $flags[$n], $n);
    }
});

test('migration 003 can run again without changing anything', function () {
    $pdo = test_pdo();
    $count = function () use ($pdo) {
        return $pdo->query("SELECT (SELECT count(*) FROM categories) || '/' || (SELECT count(*) FROM services) || '/' ||
            (SELECT count(*) FROM guide_steps) || '/' || (SELECT count(*) FROM service_documents) || '/' ||
            (SELECT count(*) FROM documents) || '/' || (SELECT count(*) FROM appointments)")->fetchColumn();
    };
    $before = $count();
    $pdo->exec(file_get_contents(PASSGO_ROOT . '/database/migrations/003_clusters.sql'));
    $pdo->exec(file_get_contents(PASSGO_ROOT . '/database/migrations/003_clusters.sql'));
    assertSame($before, $count());
    assertSame('Recycling & deposit', $pdo->query('SELECT name FROM categories WHERE id = 7')->fetchColumn());
});
