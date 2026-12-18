<?php
// Integration tests: staffed drop-off tickets (Assignment 3). Quantity band and how the person wants to be paid.

use PassGo\Integration\PayoutMethod;
use PassGo\Repository\AppointmentRepository;
use PassGo\Service\BookingException;
use PassGo\Service\BookingService;

section('Staffed drop-off ticket: quantity and payment (Assignment 3)');

// SPAR Mouzinho / SPAR Taipas are SPAR shops (voucher and loyalty card allowed); Casa Costa 1 and Minimercado Ribeiro are independent. See migration 005.
function point_id(string $name): int
{
    $st = test_pdo()->prepare('SELECT id FROM institutions WHERE name = :n AND is_dropoff_point');
    $st->execute([':n' => $name]);
    return (int) $st->fetchColumn();
}

// One drop-off service; the slot decides the point.
function dropoff_slot(string $pointName): array
{
    return [service_id_by_name('Drop off containers at a staffed point'), make_slot(point_id($pointName), 48, 3)];
}

test('a drop-off ticket stores the quantity band and the payment method', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('SPAR Mouzinho');
    $user = make_user();
    $id = (new BookingService($pdo))->book($user, $service, $slot, '200-500', 'voucher');
    $appt = (new AppointmentRepository($pdo))->findForUser($id, $user);
    assertSame('200-500', $appt['units_band']);
    assertSame('voucher', $appt['payout_method']);
    assertSame('spar', $appt['retailer']);
    assertSame('Voucher for SPAR', PayoutMethod::label($appt['payout_method'], $appt['retailer']));
});

test('cash and bank transfer are accepted at every point', function () {
    $pdo = test_pdo();
    foreach (['SPAR Mouzinho', 'Casa Costa 1'] as $name) {
        foreach (['cash', 'transfer'] as $method) {
            [$service, $slot] = dropoff_slot($name);
            $id = (new BookingService($pdo))->book(make_user(), $service, $slot, '0-50', $method);
            assertTrue($id > 0, "$name / $method");
        }
    }
});

test('a voucher or loyalty card is refused at a point that is not in a supermarket', function () {
    $pdo = test_pdo();
    foreach (['voucher', 'loyalty_card'] as $method) {
        [$service, $slot] = dropoff_slot('Casa Costa 1');
        assertThrows(BookingException::class, function () use ($pdo, $service, $slot, $method) {
            (new BookingService($pdo))->book(make_user(), $service, $slot, '0-50', $method);
        }, 'not offered');
    }
});

test('the loyalty card is accepted at a supermarket point', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('SPAR Mouzinho');
    $user = make_user();
    $id = (new BookingService($pdo))->book($user, $service, $slot, '50-200', 'loyalty_card');
    $appt = (new AppointmentRepository($pdo))->findForUser($id, $user);
    assertSame('Credit on the SPAR loyalty card', PayoutMethod::label($appt['payout_method'], $appt['retailer']));
});

test('the payment method is required, and so is the quantity', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('SPAR Mouzinho');
    assertThrows(BookingException::class, function () use ($pdo, $service, $slot) {
        (new BookingService($pdo))->book(make_user(), $service, $slot, '0-50', null);
    }, 'how you want to be paid');
    assertThrows(BookingException::class, function () use ($pdo, $service, $slot) {
        (new BookingService($pdo))->book(make_user(), $service, $slot, null, 'cash');
    }, 'how many containers');
});

test('an invented payment method or quantity is refused and no ticket is created', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('SPAR Mouzinho');
    $before = (int) $pdo->query('SELECT count(*) FROM appointments')->fetchColumn();
    foreach ([['0-50', 'bitcoin'], ['0-50', "cash'; DROP TABLE appointments;--"], ['999', 'cash']] as [$band, $method]) {
        assertThrows(BookingException::class, function () use ($pdo, $service, $slot, $band, $method) {
            (new BookingService($pdo))->book(make_user(), $service, $slot, $band, $method);
        });
    }
    assertSame($before, (int) $pdo->query('SELECT count(*) FROM appointments')->fetchColumn());
});

test('other services never keep a quantity or a payment method, even if one is sent', function () {
    $pdo = test_pdo();
    $service = service_id_by_name('Apply for a passport');
    $user = make_user();
    $slot = make_slot(institution_of_service($service));
    $id = (new BookingService($pdo))->book($user, $service, $slot, '500+', 'cash');
    $appt = (new AppointmentRepository($pdo))->findForUser($id, $user);
    assertSame(null, $appt['units_band']);
    assertSame(null, $appt['payout_method']);
});

test('the database itself refuses a payment method that is not on the list', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('SPAR Mouzinho');
    $user = make_user();
    assertThrows(PDOException::class, function () use ($pdo, $service, $slot, $user) {
        (new AppointmentRepository($pdo))->create($user, $service, $slot, 'PG-ZZZZZZ', '0-50', 'bitcoin');
    });
});

test('a time slot of an office that is not a staffed point is refused for the drop-off service', function () {
    $pdo = test_pdo();
    $service = service_id_by_name('Drop off containers at a staffed point');
    $slot = make_slot(institution_of_service(service_id_by_name('Apply for a passport')), 48, 2);
    assertThrows(BookingException::class, function () use ($pdo, $service, $slot) {
        (new BookingService($pdo))->book(make_user(), $service, $slot, '0-50', 'cash');
    }, 'not available for this service');
});

test('any of the points can be booked, and the supermarket of THAT point decides the payment options', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('SPAR Taipas');
    $user = make_user();
    $id = (new BookingService($pdo))->book($user, $service, $slot, '50-200', 'voucher');
    $appt = (new AppointmentRepository($pdo))->findForUser($id, $user);
    assertSame('SPAR Taipas', $appt['institution_name']);
    assertSame('Voucher for SPAR', PayoutMethod::label($appt['payout_method'], $appt['retailer']));
    // the same user, a point with no supermarket: a voucher is refused
    [$service2, $slot2] = dropoff_slot('Minimercado Ribeiro');
    $other = make_user();
    assertThrows(BookingException::class, function () use ($pdo, $service2, $slot2, $other) {
        (new BookingService($pdo))->book($other, $service2, $slot2, '0-50', 'voucher');
    }, 'not offered');
});

test('a user has only one active drop-off ticket, whatever the point', function () {
    $pdo = test_pdo();
    $user = make_user();
    [$service, $slotA] = dropoff_slot('Supermercado Gueifães');
    (new BookingService($pdo))->book($user, $service, $slotA, '0-50', 'cash');
    [, $slotB] = dropoff_slot('Euro Sobrado');
    assertThrows(BookingException::class, function () use ($pdo, $user, $service, $slotB) {
        (new BookingService($pdo))->book($user, $service, $slotB, '0-50', 'cash');
    }, 'already have an active appointment');
});

section('Choosing a staffed point (search, filters, distance, pages)');

use PassGo\Repository\DropoffPointRepository;

test('there are 24 real points; search by town or name; the text is only a bound value', function () {
    $repo = new DropoffPointRepository(test_pdo());
    assertSame(24, $repo->search('')['total']);
    $gaia = array_column($repo->search('Gaia')['rows'], 'name');
    sort($gaia);
    assertSame(['João Silva & Coelho, Lda', 'Recheio Vila Nova de Gaia', 'SPAR Avintes', 'Soares & Portela, Lda'], $gaia);
    assertSame(3, $repo->search('Matosinhos')['total']);
    assertSame(1, $repo->search('Mouzinho')['total'], 'by name');
    assertSame(0, $repo->search('zzzz')['total']);
    assertSame(0, $repo->search('%')['total'], 'a lone % is not a wildcard');
    assertSame(0, $repo->search("'; DROP TABLE institutions; --")['total'], 'no match, and nothing dropped');
    assertSame(24, $repo->search('')['total']);
});

test('filter by supermarket chain, or by "none" for the independent shops', function () {
    $repo = new DropoffPointRepository(test_pdo());
    assertSame(4, $repo->search('', 'spar')['total']);
    assertSame(0, $repo->search('', 'continente')['total']);
    assertSame(20, $repo->search('', 'none')['total']);
    assertSame(0, $repo->search('', 'mercadona')['total']);
    assertSame(1, $repo->search('Gaia', 'spar')['total']);
});

test('without a location the list is A to Z; with one, nearest first with a distance', function () {
    $repo = new DropoffPointRepository(test_pdo());
    $names = array_column($repo->search('')['rows'], 'name');
    $sorted = $names;
    sort($sorted, SORT_STRING);
    assertSame($sorted, $names);
    assertSame(null, $repo->search('')['rows'][0]['distance_m']);
    $near = $repo->search('', null, 41.143869, -8.612557)['rows'];   // standing at SPAR Mouzinho
    assertSame('SPAR Mouzinho', $near[0]['name']);
    assertTrue($near[0]['distance_m'] < 100);
    $d = array_column($near, 'distance_m');
    $s = $d;
    sort($s);
    assertSame($s, $d, 'distances increase down the list');
});

test('the list comes in pages of 8 and a page out of range is brought back into range', function () {
    $repo = new DropoffPointRepository(test_pdo());
    $p1 = $repo->search('', null, null, null, 1);
    $p3 = $repo->search('', null, null, null, 3);
    assertSame(3, $p1['pages']);
    assertSame(8, count($p1['rows']));
    assertSame(8, count($p3['rows']));
    assertSame([], array_intersect(array_column($p1['rows'], 'name'), array_column($p3['rows'], 'name')));
    assertSame(3, $repo->search('', null, null, null, 99)['page']);
    assertSame(1, $repo->search('', null, null, null, -5)['page']);
});

test('the points are the real ones from the list: coordinates inside the Porto area, none at 0,0, none duplicated by name', function () {
    $rows = (new DropoffPointRepository(test_pdo()))->all();
    $names = array_column($rows, 'name');
    assertSame(count($names), count(array_unique($names)));
    foreach ($rows as $r) {
        assertTrue($r['latitude'] > 41.0 && $r['latitude'] < 41.3 && $r['longitude'] > -8.8 && $r['longitude'] < -8.3, $r['name'] . ' is in the Porto area');
        assertTrue(trim($r['opening_hours']) !== '' && trim($r['address']) !== '', $r['name'] . ' has an address and hours');
    }
    assertTrue(in_array('Relay Porto P3', $names, true));
    assertTrue(!in_array('Staffed point – Centro', $names, true), 'the invented demo points are gone');
});

test('a point is found by id only if it is a staffed point', function () {
    $repo = new DropoffPointRepository(test_pdo());
    assertSame('SPAR Mouzinho', $repo->find(point_id('SPAR Mouzinho'))['name']);
    assertSame(null, $repo->find(1), 'the Loja do Cidadão is not a staffed point');
    assertSame(null, $repo->find(999999));
});
