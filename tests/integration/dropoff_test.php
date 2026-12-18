<?php
// Integration tests: staffed drop-off tickets (Assignment 3). Quantity band and how the person wants to be paid.

use PassGo\Integration\PayoutMethod;
use PassGo\Repository\AppointmentRepository;
use PassGo\Service\BookingException;
use PassGo\Service\BookingService;

section('Staffed drop-off ticket: quantity and payment (Assignment 3)');

// Centro is inside a supermarket (Continente); Campanhã is independent. See migration 002.
function dropoff_slot(string $serviceName): array
{
    $serviceId = service_id_by_name($serviceName);
    return [$serviceId, make_slot(institution_of_service($serviceId), 48, 3)];
}

test('a drop-off ticket stores the quantity band and the payment method', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('Drop off containers – Centro point');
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
    foreach (['Drop off containers – Centro point', 'Drop off containers – Campanhã point'] as $name) {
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
        [$service, $slot] = dropoff_slot('Drop off containers – Campanhã point');
        assertThrows(BookingException::class, function () use ($pdo, $service, $slot, $method) {
            (new BookingService($pdo))->book(make_user(), $service, $slot, '0-50', $method);
        }, 'not offered');
    }
});

test('the loyalty card is accepted at a supermarket point', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('Drop off containers – Centro point');
    $user = make_user();
    $id = (new BookingService($pdo))->book($user, $service, $slot, '50-200', 'loyalty_card');
    $appt = (new AppointmentRepository($pdo))->findForUser($id, $user);
    assertSame('Credit on the Continente loyalty card', PayoutMethod::label($appt['payout_method'], $appt['retailer']));
});

test('the payment method is required, and so is the quantity', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('Drop off containers – Centro point');
    assertThrows(BookingException::class, function () use ($pdo, $service, $slot) {
        (new BookingService($pdo))->book(make_user(), $service, $slot, '0-50', null);
    }, 'how you want to be paid');
    assertThrows(BookingException::class, function () use ($pdo, $service, $slot) {
        (new BookingService($pdo))->book(make_user(), $service, $slot, null, 'cash');
    }, 'how many containers');
});

test('an invented payment method or quantity is refused and no ticket is created', function () {
    $pdo = test_pdo();
    [$service, $slot] = dropoff_slot('Drop off containers – Centro point');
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
    [$service, $slot] = dropoff_slot('Drop off containers – Centro point');
    $user = make_user();
    assertThrows(PDOException::class, function () use ($pdo, $service, $slot, $user) {
        (new AppointmentRepository($pdo))->create($user, $service, $slot, 'PG-ZZZZZZ', '0-50', 'bitcoin');
    });
});
