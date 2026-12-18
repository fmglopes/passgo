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

test('the two R/Volta services stay together in "Recycling & deposit"', function () {
    $rows = (new ServiceRepository(test_pdo()))->search('', null, null, 'green');
    $rv = array_filter($rows, function ($r) { return $r['integration'] !== null; });
    assertSame(2, count($rv));
    foreach ($rv as $r) {
        assertSame('Recycling & deposit', $r['category_name']);
    }
});

test('the green theme lists the recycling and the waste services', function () {
    assertSame([
        'Ask for a home compost kit', 'Drop off containers at a staffed point', 'Find a deposit-return machine',
        'Report illegal dumping', 'Request a green-waste bin', 'Request bulky-waste collection',
    ], theme_names('green'));
});

test('the booking filter separates walk-in services from the ones that need a booking', function () {
    $repo = new ServiceRepository(test_pdo());
    $none = array_column($repo->search('', null, 'none'), 'name');
    $req = array_column($repo->search('', null, 'required'), 'name');
    assertSame(29, count($none) + count($req));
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
    assertSame(['Ask for a home compost kit', 'Find a deposit-return machine', 'Report illegal dumping', 'Request a green-waste bin', 'Request bulky-waste collection'], $walkInGreen);
    assertSame(29, count($repo->search('', null, 'maybe')));
});

test('a theme filter value is only used as a bound parameter (no SQL injection)', function () {
    $repo = new ServiceRepository(test_pdo());
    assertSame([], $repo->search('', null, null, "x' OR '1'='1"));
    assertSame(29, count($repo->search('')));
});

test('every theme has at least 5 services', function () {
    $repo = new ServiceRepository(test_pdo());
    foreach (array_keys(\PassGo\Clusters::ALL) as $key) {
        assertTrue(count($repo->search('', null, null, $key)) >= 5, "theme $key");
    }
});

test('a service that needs documents has a guide of at least 3 steps; a service with no documents has no guide', function () {
    $pdo = test_pdo();
    $rows = $pdo->query('SELECT s.id, s.name, length(s.summary) AS n,
            (SELECT count(*) FROM guide_steps g WHERE g.service_id = s.id) AS steps,
            (SELECT count(*) FROM service_documents d WHERE d.service_id = s.id) AS docs FROM services s')->fetchAll();
    assertSame(29, count($rows));
    $withDocs = 0;
    foreach ($rows as $r) {
        assertTrue((int) $r['n'] <= 300);
        if ((int) $r['docs'] > 0) {
            $withDocs++;
            assertTrue((int) $r['steps'] >= 3, $r['name'] . ' has ' . $r['steps'] . ' steps');
        } else {
            assertSame(0, (int) $r['steps'], $r['name'] . ' needs no documents, so it has no guide');
        }
    }
    assertTrue($withDocs >= 15 && $withDocs < 29);
});

test('the new walk-in services cannot be booked and the new booking services can', function () {
    $pdo = test_pdo();
    $flags = $pdo->query("SELECT name, requires_appointment FROM services WHERE id BETWEEN 11 AND 30")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (['Get your contribution statement', 'Request a European Health Insurance Card', 'Request bulky-waste collection', 'Report illegal dumping'] as $n) {
        assertFalse((bool) $flags[$n], $n);
    }
    foreach (['Register a birth', 'Apply for child benefit', 'Start working as self-employed', 'Change the owner of a vehicle'] as $n) {
        assertTrue((bool) $flags[$n], $n);
    }
});

test('migrations 003 and 005 can run again without changing anything', function () {
    $pdo = test_pdo();
    $count = function () use ($pdo) {
        return $pdo->query("SELECT (SELECT count(*) FROM categories) || '/' || (SELECT count(*) FROM services) || '/' ||
            (SELECT count(*) FROM guide_steps) || '/' || (SELECT count(*) FROM service_documents) || '/' ||
            (SELECT count(*) FROM documents) || '/' || (SELECT count(*) FROM appointments)")->fetchColumn();
    };
    $before = $count();
    // on every start the Migrator runs all files in order: 003 puts its guide steps back, 005 takes away the ones that do not belong
    foreach ([1, 2] as $round) {
        foreach (['003_clusters.sql', '004_dropoff_points.sql', '005_real_points_services.sql'] as $file) {
            $pdo->exec(file_get_contents(PASSGO_ROOT . '/database/migrations/' . $file));
        }
    }
    assertSame($before, $count());
    assertSame(24, (int) $pdo->query('SELECT count(*) FROM institutions WHERE is_dropoff_point')->fetchColumn());
    assertSame('Recycling & deposit', $pdo->query('SELECT name FROM categories WHERE id = 7')->fetchColumn());
});

test('the 12 added services: walk-in ones need no booking, the others do', function () {
    $pdo = test_pdo();
    $flags = $pdo->query("SELECT name, requires_appointment FROM services WHERE id BETWEEN 19 AND 30")->fetchAll(PDO::FETCH_KEY_PAIR);
    assertSame(12, count($flags));
    foreach (['Report a lost or stolen Citizen Card', 'Check your voter registration', 'Ask for a tax payment reference',
              'Check the points on your driving licence', 'Ask for your vaccination record', 'Request a green-waste bin',
              'Ask for a home compost kit'] as $n) {
        assertFalse((bool) $flags[$n], $n);
    }
    foreach (['Request a criminal record certificate', 'Request a tax residence certificate', 'Request a vehicle registration certificate',
              'Book a driving theory exam', 'Enrol a child in school'] as $n) {
        assertTrue((bool) $flags[$n], $n);
    }
});
