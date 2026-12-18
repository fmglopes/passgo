<?php
// Tests of the PASS GO REST API used by R/Volta: GET /api/v1/dropoff-points/ (Assignment 3).
// Rules and shape are tested without a server; authentication and HTTP behaviour in tests/flow/api_flow_test.php.

use PassGo\Api\ApiAuth;
use PassGo\Api\DropoffPoints;
use PassGo\Repository\DropoffPointRepository;
use PassGo\Service\BookingService;

putenv('PASSGO_API_KEY=test-api-key-0123456789');
putenv('PASSGO_PUBLIC_URL=https://passgo.example');

section('PASS GO API: authentication between the systems');

test('a correct key is accepted', function () {
    assertSame(null, ApiAuth::check('Bearer secret-key-1', 'secret-key-1'));
});

test('a wrong, missing or malformed key is refused', function () {
    assertSame('unauthorized', ApiAuth::check('Bearer other', 'secret-key-1'));
    assertSame('unauthorized', ApiAuth::check('Bearer secret-key-1 ', 'secret-key-1'));
    assertSame('unauthorized', ApiAuth::check('Basic secret-key-1', 'secret-key-1'));
    assertSame('unauthorized', ApiAuth::check('secret-key-1', 'secret-key-1'));
    assertSame('unauthorized', ApiAuth::check('Bearer ', 'secret-key-1'));
    assertSame('unauthorized', ApiAuth::check(null, 'secret-key-1'));
});

test('without a key on the server the API never runs open', function () {
    assertSame('not_configured', ApiAuth::check('Bearer anything', null));
    assertSame('not_configured', ApiAuth::check('Bearer ', ''));
    assertSame('not_configured', ApiAuth::check(null, ''));
});

section('PASS GO API: query rules');

test('lat and lng are optional but must come together and be real coordinates', function () {
    assertSame(null, DropoffPoints::parseQuery([])['query']['lat']);
    $ok = DropoffPoints::parseQuery(['lat' => '41.15', 'lng' => '-8.61', 'limit' => '3']);
    assertSame(41.15, $ok['query']['lat']);
    assertSame(3, $ok['query']['limit']);
    assertSame('lng', DropoffPoints::parseQuery(['lat' => '41.15'])['error'][1]);
    assertSame('lat', DropoffPoints::parseQuery(['lng' => '-8.6'])['error'][1]);
    assertSame('lat', DropoffPoints::parseQuery(['lat' => '91', 'lng' => '0'])['error'][1]);
    assertSame('lng', DropoffPoints::parseQuery(['lat' => '0', 'lng' => '181'])['error'][1]);
    assertSame('lat', DropoffPoints::parseQuery(['lat' => 'abc', 'lng' => '0'])['error'][1]);
    assertSame('lat', DropoffPoints::parseQuery(['lat' => ['1'], 'lng' => '0'])['error'][1]);
});

test('limit is a whole number between 1 and 20', function () {
    assertSame(20, DropoffPoints::parseQuery(['limit' => '20'])['query']['limit']);
    foreach (['0', '21', '-1', '2.5', 'x', '1e3', ''] as $bad) {
        assertSame('limit', DropoffPoints::parseQuery(['limit' => $bad])['error'][1], "limit=$bad");
    }
});

section('PASS GO API: what the answer contains');

function api_rows(): array
{
    return (new DropoffPointRepository(test_pdo()))->all();
}

function api_point_id(string $name): int
{
    $st = test_pdo()->prepare('SELECT id FROM institutions WHERE name = :n AND is_dropoff_point');
    $st->execute([':n' => $name]);
    return (int) $st->fetchColumn();
}

/** Remove every ticket and slot of one point, so a test can set up exactly the slots it wants. */
function api_clear_slots(int $institutionId): void
{
    $pdo = test_pdo();
    $pdo->exec('DELETE FROM appointments WHERE slot_id IN (SELECT id FROM time_slots WHERE institution_id = ' . $institutionId . ')');
    $pdo->exec('DELETE FROM time_slots WHERE institution_id = ' . $institutionId);
}

test('lists the staffed points with the public data only', function () {
    $points = DropoffPoints::build(api_rows(), DropoffPoints::parseQuery(['limit' => '20'])['query'], 'https://passgo.example/');
    assertSame(14, count($points));
    $names = array_column($points, 'name');
    assertTrue(in_array('Staffed point – Centro', $names, true));
    $centro = $points[array_search('Staffed point – Centro', $names, true)];
    assertSame('continente', $centro['retailer']);
    assertSame(['cash', 'transfer', 'voucher', 'loyalty_card'], $centro['payout_methods']);
    // one drop-off service for all points: the link names the point as well
    assertSame('https://passgo.example/book.php?service=' . $centro['service_id'] . '&point=' . $centro['id'], $centro['booking_url']);
    assertSame($centro['service_id'], $points[0]['service_id']);
    $campanha = $points[array_search('Staffed point – Campanhã', $names, true)];
    assertSame(null, $campanha['retailer']);
    assertSame(['cash', 'transfer'], $campanha['payout_methods']);
    // no personal data and no internal fields
    foreach ($points as $p) {
        assertSame(['id', 'service_id', 'name', 'address', 'city', 'latitude', 'longitude', 'opening_hours', 'retailer',
            'payout_methods', 'free_places', 'next_free_at', 'booking_url'], array_keys($p));
    }
});

test('free places count only booked tickets; cancelling gives the place back', function () {
    $pdo = test_pdo();
    $serviceId = service_id_by_name('Drop off containers at a staffed point');
    $inst = api_point_id('Staffed point – Campanhã');
    api_clear_slots($inst);
    $slot = make_slot($inst, 30, 2);
    $find = function () {
        foreach (api_rows() as $r) {
            if ($r['name'] === 'Staffed point – Campanhã') {
                return $r;
            }
        }
        return null;
    };
    assertSame(2, (int) $find()['free_places']);
    $user = make_user();
    $id = (new BookingService($pdo))->book($user, $serviceId, $slot, '0-50', 'cash');
    assertSame(1, (int) $find()['free_places']);
    (new BookingService($pdo))->cancel($user, $id);
    assertSame(2, (int) $find()['free_places']);
});

test('a point with no free place says so and has no next time', function () {
    $pdo = test_pdo();
    $serviceId = service_id_by_name('Drop off containers at a staffed point');
    $inst = api_point_id('Staffed point – Espinho');
    api_clear_slots($inst);
    $slot = make_slot($inst, 30, 1);
    (new BookingService($pdo))->book(make_user(), $serviceId, $slot, '0-50', 'cash');
    $found = false;
    foreach (DropoffPoints::build(api_rows(), DropoffPoints::parseQuery(['limit' => '20'])['query'], 'https://x') as $p) {
        if ($p['name'] === 'Staffed point – Espinho') {
            $found = true;
            assertSame(0, $p['free_places']);
            assertSame(null, $p['next_free_at']);
        }
    }
    assertTrue($found);
});

test('with a location the points get a distance, nearest first; points with no free place go last', function () {
    $pdo = test_pdo();
    $serviceId = service_id_by_name('Drop off containers at a staffed point');
    $campanha = api_point_id('Staffed point – Campanhã');
    // standing in Campanhã (41.148, -8.585): Campanhã is the nearest point
    $q = DropoffPoints::parseQuery(['lat' => '41.148', 'lng' => '-8.585', 'limit' => '20'])['query'];
    $points = DropoffPoints::build(api_rows(), $q, 'https://x');
    assertSame('Staffed point – Campanhã', $points[0]['name']);
    assertTrue($points[0]['distance_m'] < 100);
    // among the points that have places, the distance only grows (full points are put last by rule)
    $withPlaces = array_filter($points, function ($p) { return $p['free_places'] > 0; });
    $d = array_column($withPlaces, 'distance_m');
    $sorted = $d;
    sort($sorted);
    assertSame($sorted, $d, 'distances increase');
    // now fill Campanhã completely: it must drop to the end, behind every point that still has places
    api_clear_slots($campanha);
    $slot = make_slot($campanha, 30, 1);
    (new BookingService($pdo))->book(make_user(), $serviceId, $slot, '0-50', 'cash');
    $points = DropoffPoints::build(api_rows(), $q, 'https://x');
    assertTrue($points[0]['name'] !== 'Staffed point – Campanhã');
    // every point without places sits after every point with places (other tests may have filled others too)
    $seenFull = false;
    foreach ($points as $p) {
        if ($p['free_places'] === 0) {
            $seenFull = true;
        } else {
            assertTrue(!$seenFull, 'a point with places comes after a full one: ' . $p['name']);
        }
    }
    $names = array_column(array_filter($points, function ($p) { return $p['free_places'] === 0; }), 'name');
    assertTrue(in_array('Staffed point – Campanhã', $names, true));
});

test('the limit cuts the list', function () {
    $q = DropoffPoints::parseQuery(['limit' => '1'])['query'];
    assertSame(1, count(DropoffPoints::build(api_rows(), $q, 'https://x')));
    assertSame(10, count(DropoffPoints::build(api_rows(), DropoffPoints::parseQuery([])['query'], 'https://x')), 'default limit is 10');
});

test('the machine lookup service is not a drop-off point', function () {
    foreach (api_rows() as $r) {
        assertTrue($r['name'] !== 'Porto Environment Office');
    }
});

test('distance between two known points is about right', function () {
    // Porto Aliados to Porto Casa da Musica is roughly 2.2 km
    $d = DropoffPoints::distanceMetres(41.1480, -8.6110, 41.1590, -8.6300);
    assertTrue($d > 1500 && $d < 2600, "distance $d");
    assertSame(0, DropoffPoints::distanceMetres(41.1, -8.6, 41.1, -8.6));
});
