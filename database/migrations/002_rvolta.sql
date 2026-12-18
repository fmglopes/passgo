-- PASS GO — migration 002: R/Volta integration (Assignment 3).
-- IDEMPOTENT: safe to run on every start (bin/setup_db.php does), on a fresh database or on the live one.
-- It only ADDS columns/rows; it never deletes or rewrites existing bookings.
-- Demo data below is ILLUSTRATIVE (names, addresses, coordinates, hours, steps), like seed.sql.
SET client_min_messages TO WARNING;

-- ------------------------------------------------------------ new columns
-- Where an institution is (to ask R/Volta for machines nearby).
ALTER TABLE institutions ADD COLUMN IF NOT EXISTS latitude  NUMERIC(9,6) CHECK (latitude  BETWEEN  -90 AND  90);
ALTER TABLE institutions ADD COLUMN IF NOT EXISTS longitude NUMERIC(9,6) CHECK (longitude BETWEEN -180 AND 180);

-- Which services show R/Volta data (find a machine) or ask for a quantity (drop off at a staffed point).
ALTER TABLE services ADD COLUMN IF NOT EXISTS integration VARCHAR(20)
    CHECK (integration IN ('rvolta_find', 'rvolta_dropoff'));

-- Approximate quantity of containers for a drop-off ticket (bands, because it is an estimate).
ALTER TABLE appointments ADD COLUMN IF NOT EXISTS units_band VARCHAR(10)
    CHECK (units_band IN ('0-50', '50-200', '200-500', '500+'));

-- A staffed point can belong to a supermarket chain. Then the person may choose a shop voucher or a
-- loyalty-card credit as well as cash or bank transfer.
ALTER TABLE institutions ADD COLUMN IF NOT EXISTS retailer VARCHAR(20)
    CHECK (retailer IN ('continente', 'pingo_doce', 'lidl'));

-- How the person wants to receive the money for the containers (staffed-point tickets only).
ALTER TABLE appointments ADD COLUMN IF NOT EXISTS payout_method VARCHAR(20)
    CHECK (payout_method IN ('cash', 'transfer', 'voucher', 'loyalty_card'));

-- --------------------------------------------- coordinates for existing demo institutions (illustrative)
UPDATE institutions SET latitude = 41.1496, longitude = -8.6110 WHERE id = 1 AND latitude IS NULL;
UPDATE institutions SET latitude = 41.1579, longitude = -8.6291 WHERE id = 2 AND latitude IS NULL;
UPDATE institutions SET latitude = 41.1621, longitude = -8.6070 WHERE id = 3 AND latitude IS NULL;
UPDATE institutions SET latitude = 41.1402, longitude = -8.6025 WHERE id = 4 AND latitude IS NULL;
UPDATE institutions SET latitude = 41.1580, longitude = -8.6190 WHERE id = 5 AND latitude IS NULL;
UPDATE institutions SET latitude = 41.1688, longitude = -8.6330 WHERE id = 6 AND latitude IS NULL;

-- ----------------------------------------------------------------- content
INSERT INTO categories (id, name, slug) VALUES (7, 'Environment', 'environment')
ON CONFLICT DO NOTHING;

-- 7 = municipal office that "owns" the find-a-machine service (no slots needed).
-- 8 and 9 = staffed drop-off points for larger quantities, by appointment. They belong to PASS GO:
-- R/Volta only has automatic machines (and kiosks), so staffed points are not in its data.
INSERT INTO institutions (id, name, address, city, phone, opening_hours, website, latitude, longitude) VALUES
 (7, 'Porto Environment Office',  'Rua do Ambiente 12, 4000-007',   'Porto', '+351 220 000 007', 'Mon–Fri 09:00–17:00', NULL, 41.1550, -8.6200),
 (8, 'Staffed point – Centro',    'Rua da Reciclagem 5, 4000-008',  'Porto', '+351 220 000 008', 'Mon–Fri 09:00–17:00', NULL, 41.1480, -8.6120),
 (9, 'Staffed point – Campanhã',  'Rua do Vidro 20, 4000-009',      'Porto', '+351 220 000 009', 'Mon–Fri 09:00–17:00', NULL, 41.1480, -8.5850)
ON CONFLICT DO NOTHING;

INSERT INTO services (id, institution_id, category_id, name, summary, description, estimated_minutes, requires_appointment, integration) VALUES
 (8, 7, 7, 'Find a deposit-return machine',
     'See which automatic machines near you still have space for your bottles and containers.',
     'Automatic deposit-return machines have no appointment: you just go. This page shows the nearest machines and how full each one is, using live data from R/Volta. When a machine is almost full your visit may not result in a delivery, so check the level before you go.',
     10, FALSE, 'rvolta_find'),
 (9, 8, 7, 'Drop off containers – Centro point',
     'Book a time to hand in a larger quantity of containers at a staffed point.',
     'Staffed points receive containers from a person, so you book a time and say roughly how many containers you will bring. This lets the point prepare for your delivery.',
     15, TRUE, 'rvolta_dropoff'),
 (10, 9, 7, 'Drop off containers – Campanhã point',
     'Book a time to hand in a larger quantity of containers at a staffed point.',
     'Staffed points receive containers from a person, so you book a time and say roughly how many containers you will bring. This lets the point prepare for your delivery.',
     15, TRUE, 'rvolta_dropoff')
ON CONFLICT DO NOTHING;

-- Demo: the Centro point is inside a supermarket (voucher and loyalty card possible); Campanhã is independent.
UPDATE institutions SET retailer = 'continente' WHERE id = 8 AND retailer IS NULL;

-- Wording of the two drop-off services (also applied on a database that already has the first version).
UPDATE services SET description = 'Staffed points receive containers from a person, so you book a time, say roughly how many containers you will bring and choose how you want to be paid: cash or bank transfer, or, at a point inside a supermarket, a shop voucher or credit on the loyalty card. Payment details are given at the desk; PASS GO does not store bank data.'
 WHERE id IN (9, 10);

INSERT INTO guide_steps (service_id, position, title, description) VALUES
 (8, 1, 'Check how full the machines are', 'Open the list below. Green means plenty of space. If a machine is almost full, your visit may not result in a delivery.'),
 (8, 2, 'Choose a machine with space', 'Prefer a machine under 80 % full. If every nearby machine is almost full, consider booking a drop-off at a staffed point.'),
 (8, 3, 'Prepare your containers', 'Follow the instructions shown on the machine about which containers it accepts and how to prepare them.'),
 (8, 4, 'Deposit your containers', 'Follow the steps on the machine screen and keep any receipt it gives you.'),
 (9, 1, 'Choose a day and time', 'Book a time slot. This is your digital queue ticket.'),
 (9, 2, 'Say roughly how many containers', 'Pick the closest quantity band. It does not have to be exact: it only helps the point to prepare.'),
 (9, 3, 'Bring your containers and your ticket', 'Go to the staffed point at your time and show the ticket code at the desk.'),
 (9, 4, 'Hand in your containers', 'A member of staff receives your containers.'),
 (10, 1, 'Choose a day and time', 'Book a time slot. This is your digital queue ticket.'),
 (10, 2, 'Say roughly how many containers', 'Pick the closest quantity band. It does not have to be exact: it only helps the point to prepare.'),
 (10, 3, 'Bring your containers and your ticket', 'Go to the staffed point at your time and show the ticket code at the desk.'),
 (10, 4, 'Hand in your containers', 'A member of staff receives your containers.')
ON CONFLICT DO NOTHING;

-- Keep serial sequences in sync with the explicit ids above.
SELECT setval(pg_get_serial_sequence('categories',   'id'), (SELECT max(id) FROM categories))   WHERE (SELECT max(id) FROM categories)   IS NOT NULL;
SELECT setval(pg_get_serial_sequence('institutions', 'id'), (SELECT max(id) FROM institutions)) WHERE (SELECT max(id) FROM institutions) IS NOT NULL;
SELECT setval(pg_get_serial_sequence('services',     'id'), (SELECT max(id) FROM services))     WHERE (SELECT max(id) FROM services)     IS NOT NULL;
