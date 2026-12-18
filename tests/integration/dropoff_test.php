<?php
// Integration tests: staffed drop-off tickets (Assignment 3). Quantity band and how the person wants to be paid.

use PassGo\Integration\PayoutMethod;
use PassGo\Repository\AppointmentRepository;
use PassGo\Service\BookingException;
use PassGo\Service\BookingService;

section('Staffed drop-off ticket: quantity and payment (Assignment 3)');

// Centro is inside a supermarket (Continente); Campanhã is independent. See migration 002.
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
    [$service, $slot] = dropoff_slot('Staffed point – Centro');
    $user = make_user();
    $id = (new BookingService($pdo))->book($user, $service, $slot, '200-500', 'voucher');
    $appt = (new AppointmentRepository($pdo))->findForUser($id, $user);
    assertSame('200-500', $appt['units_band']);
    assertSame('voucher', $appt['payout_method']);
    assertSame('continente', $appt['retailer']);
    assertSame('Voucher for Continente', PayoutMethod::label($appt['payout_method'], $appt['retailer']));
});

test('cash and bank transfer are accepted at every point', function () {
    $pdo = test_pdo();
    foreach (['Staffed point – Centro', 'Staffed point – Campanhã'] as $name) {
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
        [$service, $slot] = dropoff_slot('Staffed point – Campanhã');
        assertThrows(BookingException::class, function () use ($pdo, $service, $slot, $method) {
            (new BookingService($pdo))->book(make_user(), $service, $slot, '0-50', $method);
        }, 'not offered');
    }
});

test('the loyalty card is accepted at a supermarket point', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('Staffed point – Centro');
    $user = make_user();
    $id = (new BookingService($pdo))->book($user, $service, $slot, '50-200', 'loyalty_card');
    $appt = (new AppointmentRepository($pdo))->findForUser($id, $user);
    assertSame('Credit on the Continente loyalty card', PayoutMethod::label($appt['payout_method'], $appt['retailer']));
});

test('the payment method is required, and so is the quantity', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('Staffed point – Centro');
    assertThrows(BookingException::class, function () use ($pdo, $service, $slot) {
        (new BookingService($pdo))->book(make_user(), $service, $slot, '0-50', null);
    }, 'how you want to be paid');
    assertThrows(BookingException::class, function () use ($pdo, $service, $slot) {
        (new BookingService($pdo))->book(make_user(), $service, $slot, null, 'cash');
    }, 'how many containers');
});

test('an invented payment method or quantity is refused and no ticket is created', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('Staffed point – Centro');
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
    [$service, $slot] = dropoff_slot('Staffed point – Centro');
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
    [$service, $slot] = dropoff_slot('Staffed point – Gondomar (Lidl)');
    $user = make_user();
    $id = (new BookingService($pdo))->book($user, $service, $slot, '50-200', 'voucher');
    $appt = (new AppointmentRepository($pdo))->findForUser($id, $user);
    assertSame('Staffed point – Gondomar (Lidl)', $appt['institution_name']);
    assertSame('Voucher for Lidl', PayoutMethod::label($appt['payout_method'], $appt['retailer']));
    // the same user, a point with no supermarket: a voucher is refused
    [$service2, $slot2] = dropoff_slot('Staffed point – Espinho');
    $other = make_user();
    assertThrows(BookingException::class, function () use ($pdo, $service2, $slot2, $other) {
        (new BookingService($pdo))->book($other, $service2, $slot2, '0-50', 'voucher');
    }, 'not offered');
});

test('a user has only one active drop-off ticket, whatever the point', function () {
    $pdo = test_pdo();
    $user = make_user();
    [$service, $slotA] = dropoff_slot('Staffed point – Maia (Continente)');
    (new BookingService($pdo))->book($user, $service, $slotA, '0-50', 'cash');
    [, $slotB] = dropoff_slot('Staffed point – Valongo (Pingo Doce)');
    assertThrows(BookingException::class, function () use ($pdo, $user, $service, $slotB) {
        (new BookingService($pdo))->book($user, $service, $slotB, '0-50', 'cash');
    }, 'already have an active appointment');
});

section('Choosing a staffed point (search, filters, distance, pages)');

use PassGo\Repository\DropoffPointRepository;

test('there are 14 points; search by town or name; the text is only a bound value', function () {
    $repo = new DropoffPointRepository(test_pdo());
    assertSame(14, $repo->search('')['total']);
    $gaia = array_column($repo->search('Gaia')['rows'], 'name');
    sort($gaia);
    assertSame(['Staffed point – Gaia Centro (Continente)', 'Staffed point – Gaia Santo Ovídio (Lidl)'], $gaia);
    assertSame(1, $repo->search('Matosinhos')['total']);
    assertSame(0, $repo->search('zzzz')['total']);
    assertSame(0, $repo->search('%')['total'], 'a lone % is not a wildcard');
    assertSame(14, $repo->search("'; DROP TABLE institutions; --")['total'] + 14, 'no match, and nothing dropped');
    assertSame(14, $repo->search('')['total']);
});

test('filter by supermarket chain, or by "none" for the municipal points', function () {
    $repo = new DropoffPointRepository(test_pdo());
    assertSame(5, $repo->search('', 'continente')['total']);
    assertSame(3, $repo->search('', 'pingo_doce')['total']);
    assertSame(3, $repo->search('', 'lidl')['total']);
    assertSame(3, $repo->search('', 'none')['total']);
    assertSame(0, $repo->search('', 'mercadona')['total']);
    assertSame(1, $repo->search('Gaia', 'lidl')['total']);
});

test('without a location the list is A to Z; with one, nearest first with a distance', function () {
    $repo = new DropoffPointRepository(test_pdo());
    $names = array_column($repo->search('')['rows'], 'name');
    $sorted = $names;
    sort($sorted);
    assertSame($sorted, $names);
    assertSame(null, $repo->search('')['rows'][0]['distance_m']);
    $near = $repo->search('', null, 41.148, -8.585)['rows'];   // standing at Campanhã
    assertSame('Staffed point – Campanhã', $near[0]['name']);
    assertTrue($near[0]['distance_m'] < 100);
    $d = array_column($near, 'distance_m');
    $s = $d;
    sort($s);
    assertSame($s, $d, 'distances increase down the list');
});

test('the list comes in pages of 8 and a page out of range is brought back into range', function () {
    $repo = new DropoffPointRepository(test_pdo());
    $p1 = $repo->search('', null, null, null, 1);
    $p2 = $repo->search('', null, null, null, 2);
    assertSame(2, $p1['pages']);
    assertSame(8, count($p1['rows']));
    assertSame(6, count($p2['rows']));
    assertSame([], array_intersect(array_column($p1['rows'], 'name'), array_column($p2['rows'], 'name')));
    assertSame(2, $repo->search('', null, null, null, 99)['page']);
    assertSame(1, $repo->search('', null, null, null, -5)['page']);
});

test('a point is found by id only if it is a staffed point', function () {
    $repo = new DropoffPointRepository(test_pdo());
    assertSame('Staffed point – Centro', $repo->find(point_id('Staffed point – Centro'))['name']);
    assertSame(null, $repo->find(1), 'the Loja do Cidadão is not a staffed point');
    assertSame(null, $repo->find(999999));
}
);
