-- PASS GO — migration 004: ONE drop-off service, with many staffed points to choose from.
-- IDEMPOTENT, like 002 and 003. Bookings that already exist are kept (moved to the single service).
SET client_min_messages TO WARNING;

-- A staffed point is an institution flagged here. It has its own time slots and, optionally, a supermarket chain.
ALTER TABLE institutions ADD COLUMN IF NOT EXISTS is_dropoff_point BOOLEAN NOT NULL DEFAULT FALSE;
-- The points themselves (real shops, from the project's list) are added by migration 005.

-- ---------------------------------------------------------------- one service
-- Service 9 becomes the single drop-off service. It belongs to the municipal office (no points of its own).
UPDATE services SET
    name = 'Drop off containers at a staffed point',
    institution_id = 7,
    summary = 'Choose a staffed point, book a time and hand in a larger quantity of containers.',
    description = 'Staffed points receive containers from a person. You choose the point (by name, town or distance), book a time, say roughly how many containers you will bring and choose how you want to be paid: cash or bank transfer, or, at a point inside a supermarket, a shop voucher or credit on the loyalty card. Payment details are given at the desk; PASS GO does not store bank data.'
 WHERE id = 9;

UPDATE guide_steps SET title = 'Choose a staffed point', description = 'Search by name or town, or sort by distance.'
 WHERE service_id = 9 AND position = 1;
UPDATE guide_steps SET title = 'Choose a day and time', description = 'Book a time slot at that point. This is your digital queue ticket.'
 WHERE service_id = 9 AND position = 2;
UPDATE guide_steps SET title = 'Say roughly how many containers and how you want to be paid', description = 'Pick the closest quantity band (it does not have to be exact) and a way of being paid. Voucher and loyalty card only exist at points inside a supermarket.'
 WHERE service_id = 9 AND position = 3;
UPDATE guide_steps SET title = 'Bring your containers and your ticket', description = 'Go to the point at your time and show the ticket code at the desk. A member of staff receives your containers.'
 WHERE service_id = 9 AND position = 4;

-- Service 10 (the second point) is folded into service 9. Existing tickets move with it, unless the user already
-- has an active ticket on service 9 (the database allows only one active ticket per service and user).
UPDATE appointments a SET service_id = 9
 WHERE a.service_id = 10
   AND NOT (a.status = 'booked' AND EXISTS (
        SELECT 1 FROM appointments b WHERE b.user_id = a.user_id AND b.service_id = 9 AND b.status = 'booked'));
DELETE FROM services WHERE id = 10 AND NOT EXISTS (SELECT 1 FROM appointments WHERE service_id = 10);

SELECT setval(pg_get_serial_sequence('institutions', 'id'), GREATEST((SELECT max(id) FROM institutions), 1));
