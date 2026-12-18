-- PASS GO — migration 004: ONE drop-off service, with many staffed points to choose from.
-- IDEMPOTENT, like 002 and 003. Bookings that already exist are kept (moved to the single service).
-- The points below are ILLUSTRATIVE demo data (names, addresses, coordinates), like the rest of the seed.
SET client_min_messages TO WARNING;

-- A staffed point is an institution flagged here. It has its own time slots and, optionally, a supermarket chain.
ALTER TABLE institutions ADD COLUMN IF NOT EXISTS is_dropoff_point BOOLEAN NOT NULL DEFAULT FALSE;
UPDATE institutions SET is_dropoff_point = TRUE WHERE id IN (8, 9);

INSERT INTO institutions (id, name, address, city, phone, opening_hours, website, latitude, longitude, retailer, is_dropoff_point) VALUES
 (10, 'Staffed point – Boavista (Pingo Doce)',        'Avenida da Reciclagem 120, 4100-010', 'Porto',               '+351 220 000 010', 'Mon–Sat 09:00–18:00', NULL, 41.1580, -8.6300, 'pingo_doce', TRUE),
 (11, 'Staffed point – Bonfim (Lidl)',                'Rua do Vidro 88, 4300-011',           'Porto',               '+351 220 000 011', 'Mon–Sat 09:00–18:00', NULL, 41.1490, -8.5950, 'lidl',       TRUE),
 (12, 'Staffed point – Foz (Continente)',             'Rua do Plástico 14, 4150-012',        'Porto',               '+351 220 000 012', 'Mon–Sat 09:00–19:00', NULL, 41.1500, -8.6770, 'continente', TRUE),
 (13, 'Staffed point – Matosinhos (Pingo Doce)',      'Rua das Latas 31, 4450-013',          'Matosinhos',          '+351 220 000 013', 'Mon–Sat 09:00–18:00', NULL, 41.1840, -8.6900, 'pingo_doce', TRUE),
 (14, 'Staffed point – Gaia Centro (Continente)',     'Avenida do Cartão 7, 4400-014',       'Vila Nova de Gaia',   '+351 220 000 014', 'Mon–Sat 09:00–19:00', NULL, 41.1230, -8.6130, 'continente', TRUE),
 (15, 'Staffed point – Gaia Santo Ovídio (Lidl)',     'Rua do Metal 52, 4400-015',           'Vila Nova de Gaia',   '+351 220 000 015', 'Mon–Sat 09:00–18:00', NULL, 41.1130, -8.5970, 'lidl',       TRUE),
 (16, 'Staffed point – Maia (Continente)',            'Rua da Embalagem 9, 4425-016',        'Maia',                '+351 220 000 016', 'Mon–Sat 09:00–19:00', NULL, 41.2330, -8.6210, 'continente', TRUE),
 (17, 'Staffed point – Gondomar (Lidl)',              'Rua da Garrafa 40, 4420-017',         'Gondomar',            '+351 220 000 017', 'Mon–Sat 09:00–18:00', NULL, 41.1440, -8.5300, 'lidl',       TRUE),
 (18, 'Staffed point – Valongo (Pingo Doce)',         'Avenida do Vasilhame 3, 4440-018',    'Valongo',             '+351 220 000 018', 'Mon–Sat 09:00–18:00', NULL, 41.1890, -8.4980, 'pingo_doce', TRUE),
 (19, 'Staffed point – Póvoa de Varzim',              'Rua do Mar 77, 4490-019',             'Póvoa de Varzim',     '+351 220 000 019', 'Mon–Fri 09:00–17:00', NULL, 41.3830, -8.7620, NULL,         TRUE),
 (20, 'Staffed point – Espinho',                      'Rua da Praia 15, 4500-020',           'Espinho',             '+351 220 000 020', 'Mon–Fri 09:00–17:00', NULL, 41.0070, -8.6410, NULL,         TRUE),
 (21, 'Staffed point – Braga (Continente)',           'Avenida da Bandeira 60, 4700-021',    'Braga',               '+351 220 000 021', 'Mon–Sat 09:00–19:00', NULL, 41.5500, -8.4200, 'continente', TRUE)
ON CONFLICT DO NOTHING;

-- ---------------------------------------------------------------- one service
-- Service 9 becomes the single drop-off service. It belongs to the municipal office (no points of its own).
UPDATE services SET
    name = 'Drop off containers at a staffed point',
    institution_id = 7,
    summary = 'Choose a staffed point, book a time and hand in a larger quantity of containers.',
    description = 'Staffed points receive containers from a person. You choose the point (by name, town or distance), book a time, say roughly how many containers you will bring and choose how you want to be paid: cash or bank transfer, or, at a point inside a supermarket, a shop voucher or credit on the loyalty card. Payment details are given at the desk; PASS GO does not store bank data.'
 WHERE id = 9;

UPDATE guide_steps SET title = 'Choose a staffed point', description = 'Search by name or town, or sort by distance. Each point shows how many places are still free.'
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
