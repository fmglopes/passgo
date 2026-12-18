-- PASS GO — migration 005: the REAL staffed points, 12 more services (at least 5 per theme) and no guide where
-- no documents are needed. IDEMPOTENT, like 002-004: safe on every start, on a fresh or on the live database.
-- Real points: names, addresses, opening hours and coordinates come from the project's list of collection points
-- (the coordinates are those of the "directions" link of each point). The services and the payment rules are demo content.
SET client_min_messages TO WARNING;

-- SPAR is now also a chain that can offer a voucher or loyalty-card credit.
ALTER TABLE institutions DROP CONSTRAINT IF EXISTS institutions_retailer_check;
ALTER TABLE institutions ADD CONSTRAINT institutions_retailer_check
    CHECK (retailer IN ('continente', 'pingo_doce', 'lidl', 'spar'));

-- ---------------------------------------------------- the earlier invented points are replaced by the real ones
-- (they were demo data). A point that already has tickets is kept for the history, but is no longer offered.
DELETE FROM time_slots t
 WHERE t.institution_id IN (SELECT id FROM institutions WHERE name LIKE 'Staffed point – %')
   AND NOT EXISTS (SELECT 1 FROM appointments a WHERE a.slot_id = t.id);
DELETE FROM institutions i
 WHERE i.name LIKE 'Staffed point – %'
   AND NOT EXISTS (SELECT 1 FROM time_slots t WHERE t.institution_id = i.id)
   AND NOT EXISTS (SELECT 1 FROM services s WHERE s.institution_id = i.id);
UPDATE institutions SET is_dropoff_point = FALSE WHERE name LIKE 'Staffed point – %';

INSERT INTO institutions (id, name, address, city, phone, opening_hours, website, latitude, longitude, retailer, is_dropoff_point) VALUES
 (30, 'Supermercado Multipoupar', 'Rua Monte Xisto, 234, 4460-044', 'Matosinhos', NULL, 'Mon–Sat: 10:00–13:00, 16:00–20:00', NULL, 41.199517, -8.671485, NULL, TRUE),
 (31, 'Casa Costa 3', 'Estrada Dom Miguel 288, 4435-677', 'Gondomar', NULL, 'Mon–Sat: 09:00–20:00 · Sun: 09:00–13:00', NULL, 41.19084, -8.5229, NULL, TRUE),
 (32, 'Casa Costa 1', 'Rua São Roque da Lameira 730, 4350-300', 'Porto', NULL, 'Mon–Sat: 09:00–20:00', NULL, 41.16289, -8.57384, NULL, TRUE),
 (33, 'Mercearia do Miguel', 'Rua do Regadio 815, 4460-101', 'Matosinhos', NULL, 'Mon–Tue: 09:30–12:30, 15:00–20:00 · Wed: 09:30–12:30, 16:00–20:00 · Thu–Sat: 09:30–12:30, 15:00–20:00', NULL, 41.19549, -8.67437, NULL, TRUE),
 (34, 'Soares & Portela, Lda', 'Rua Vera Cruz, nº 7, 4400-332', 'Vila Nova de Gaia', NULL, 'Mon–Fri: 08:00–13:00, 15:00–19:00 · Sat: 08:00–13:00, 15:00–18:00', NULL, 41.134444, -8.630726, NULL, TRUE),
 (35, 'Mercado e Takeaway Apetitoso', 'Rua do Campo Alegre Nº 1646, 4150-176', 'Porto', NULL, 'Mon–Sun: 08:00–22:00', NULL, 41.15435, -8.64686, NULL, TRUE),
 (36, 'Meu Super Alfredo Magalhães', 'Rua Dr. Alfredo Magalhães Nº 94, 4000-062', 'Porto', NULL, 'Mon–Fri: 09:00–20:00 · Sat: 09:00–17:00', NULL, 41.154884, -8.609113, NULL, TRUE),
 (37, 'SPAR St. Catarina', 'Rua de Santa Catarina Nº 62, 4000-441', 'Porto', NULL, 'Mon–Sat: 08:30–23:59 · Sun: 08:59–23:59', NULL, 41.146769, -8.606828, 'spar', TRUE),
 (38, 'SPAR Mouzinho', 'Rua Mouzinho da Silveira 254, 4000-542', 'Porto', NULL, 'Mon–Sun: 08:30–23:59', NULL, 41.143869, -8.612557, 'spar', TRUE),
 (39, 'Alaska Discount International', 'Rua Oliveira Monteiro 27, 4050-442', 'Porto', NULL, 'Mon–Sun: 10:00–23:00', NULL, 41.15739, -8.62147, NULL, TRUE),
 (40, 'Eduardo Moura', 'Rua Central de Ermentão, 25, 4420-079', 'Gondomar', NULL, 'Mon–Fri: 08:30–20:00 · Sat: 08:30–19:00', NULL, 41.12983, -8.54166, NULL, TRUE),
 (41, 'Duquescash, SA (Areosa)', 'Rua D. Afonso Henriques, Nº 294, 4435-006', 'Gondomar', NULL, 'Mon–Fri: 09:30–19:00 · Sat: 09:30–17:00', NULL, 41.17271, -8.55665, NULL, TRUE),
 (42, 'João Silva & Coelho, Lda', 'Av. Gomes Júnior, 88, Madalena, 4405-750', 'Vila Nova de Gaia', NULL, 'Mon–Sat: 08:00–20:00 · Sun: 08:00–13:00', NULL, 41.110275, -8.63548, NULL, TRUE),
 (43, 'Recheio Vila Nova de Gaia', 'Avenida Ramos Pinto, nº 88, 4400-307', 'Vila Nova de Gaia', NULL, 'Mon–Fri: 08:00–19:00 · Sat: 08:00–18:00', NULL, 41.13673, -8.618227, NULL, TRUE),
 (44, 'SPAR Avintes', 'Rua 5 de Outubro, 129, 4430-803', 'Vila Nova de Gaia', NULL, 'Mon–Wed: 07:00–21:00 · Thu–Fri: 07:00–13:00 · Sat: 07:00–08:00 · Sun: 08:00–13:00', NULL, 41.11379, -8.56133, 'spar', TRUE),
 (45, 'Minimercado Camila', 'Rua Dom Nuno Álvares Pereira, Nº 790, 4450-215', 'Matosinhos', NULL, 'Mon–Fri: 08:30–13:00, 14:00–20:00 · Sat: 08:30–13:00, 14:00–19:00 · Sun: 09:00–13:00', NULL, 41.173667, -8.675213, NULL, TRUE),
 (46, 'SPAR Taipas', 'Rua das Taipas, Nº 68 R/C Dt, 4050-597', 'Porto', NULL, 'Mon–Sat: 08:30–20:30 · Sun: 09:00–20:00', NULL, 41.142936, -8.617385, 'spar', TRUE),
 (47, 'Supermercado Gueifães', 'Rua Manuel Ferreira Pinto Nº 88, 4470-077', 'Maia', NULL, 'Mon–Sat: 08:30–20:00 · Sun: 08:30–13:00', NULL, 41.2208, -8.60372, NULL, TRUE),
 (48, 'Minimercado Ribeiro', 'Rua Humberto Delgado, 778, 4445-450', 'Valongo', NULL, 'Mon–Sat: 08:00–13:00, 15:00–20:00', NULL, 41.21102, -8.5361, NULL, TRUE),
 (49, 'Relay Porto Embarque', 'Aeroporto Francisco Sá Carneiro, 4470-558', 'Maia', NULL, 'Mon–Sun: 05:30–22:00', NULL, 41.2387, -8.66755, NULL, TRUE),
 (50, 'Força de vencer', 'Rua São João Paulo II nº201, 4580-421', 'Paredes', NULL, 'Mon: 08:00–19:00 · Tue–Wed: 09:00–19:00 · Thu: 09:00–21:00 · Fri: 09:00–19:00 · Sat: 08:00–19:00', NULL, 41.23028, -8.43292, NULL, TRUE),
 (51, 'Relay Porto P3', 'Aeroporto Francisco Sá Carneiro, 4470-558', 'Maia', NULL, 'Mon–Sun: 06:00–21:00', NULL, 41.2387, -8.66755, NULL, TRUE),
 (52, 'Relay Porto Chegadas', 'Aeroporto Francisco Sá Carneiro, 4470-558', 'Maia', NULL, 'Mon: 06:30–23:00 · Tue: 06:00–23:00 · Wed–Sun: 06:30–23:00', NULL, 41.2387, -8.66755, NULL, TRUE),
 (53, 'Euro Sobrado', 'Rua São João de Sobrado 1940, Sobrado, 4440-339', 'Valongo', NULL, 'Mon–Sat: 08:00–20:00 · Sun: 08:00–13:00', NULL, 41.21627, -8.46079, NULL, TRUE)
ON CONFLICT DO NOTHING;

UPDATE guide_steps SET description = 'Search by name or town, or sort by distance from you.'
 WHERE service_id = 9 AND position = 1;

-- ------------------------------------------------------------------ 12 new services
-- Walk-in services (no booking) that need no documents have no checklist and no guide.
INSERT INTO services (id, institution_id, category_id, name, summary, description, estimated_minutes, requires_appointment) VALUES
 (19, 1, 1, 'Request a criminal record certificate',
     'Ask for the certificate that shows you have no criminal record.',
     'Use this service when an employer, a school or another country asks for a criminal record certificate. Your identification is needed.', 15, TRUE),
 (20, 1, 1, 'Report a lost or stolen Citizen Card',
     'Tell the office that your card is gone so it cannot be misused.',
     'Use this service as soon as you notice that your Citizen Card was lost or stolen. The card is blocked. You can walk in; no booking is needed.', 10, FALSE),
 (21, 5, 5, 'Check your voter registration',
     'Find out where you are registered to vote.',
     'Use this service to confirm the parish where you are registered and the place where you vote. You can walk in; no booking is needed.', 5, FALSE),
 (22, 2, 2, 'Ask for a tax payment reference',
     'Get the reference you need to pay a tax debt at a cash machine or online.',
     'Use this service when you owe tax and need a payment reference. You can walk in; no booking is needed.', 10, FALSE),
 (23, 2, 2, 'Request a tax residence certificate',
     'Ask for proof of where you are resident for tax purposes.',
     'Use this service when a foreign office or a bank asks you to prove your tax residence.', 20, TRUE),
 (24, 4, 4, 'Request a vehicle registration certificate',
     'Ask for a certificate with the data of a registered vehicle.',
     'Use this service when you need an official copy of the registration data of a vehicle you own.', 15, TRUE),
 (25, 4, 4, 'Book a driving theory exam',
     'Reserve a place for the theory part of the driving test.',
     'Use this service when you finished your driving lessons and want a date for the theory exam. Your identification is needed.', 20, TRUE),
 (26, 4, 4, 'Check the points on your driving licence',
     'See how many points your licence has and why points were removed.',
     'Use this service to see the balance of points on your driving licence. You can walk in; no booking is needed.', 5, FALSE),
 (27, 6, 6, 'Ask for your vaccination record',
     'Get a copy of the vaccines you have taken.',
     'Use this service when a school, a job or a trip requires proof of your vaccines. You can walk in; no booking is needed.', 10, FALSE),
 (28, 5, 8, 'Enrol a child in school',
     'Start the enrolment of a child in a public school.',
     'Use this service to enrol a child in a public school near your home. Identification of the child and of the guardian is needed.', 25, TRUE),
 (29, 7, 10, 'Request a green-waste bin',
     'Ask for a bin for garden waste such as branches and leaves.',
     'Use this service if you have a garden and want a separate bin for green waste. You can walk in; no booking is needed.', 5, FALSE),
 (30, 7, 10, 'Ask for a home compost kit',
     'Receive a kit to turn kitchen waste into compost.',
     'Use this service to ask the municipality for a free kit to make compost at home. You can walk in; no booking is needed.', 5, FALSE)
ON CONFLICT DO NOTHING;

INSERT INTO service_documents (service_id, document_id, is_required, note) VALUES
 (19, 1, TRUE,  NULL),
 (19, 3, TRUE,  NULL),
 (23, 1, TRUE,  NULL),
 (23, 3, TRUE,  NULL),
 (23, 2, TRUE,  'Shows where you live.'),
 (24, 1, TRUE,  NULL),
 (24, 13, TRUE, 'The document of the vehicle.'),
 (25, 1, TRUE,  NULL),
 (25, 8, TRUE,  'The medical certificate for the driving licence.'),
 (28, 1, TRUE,  'Of the guardian.'),
 (28, 4, TRUE,  'Birth certificate of the child.'),
 (28, 2, TRUE,  'Shows where the child lives.')
ON CONFLICT DO NOTHING;

INSERT INTO guide_steps (service_id, position, title, description) VALUES
 (19, 1, 'Check what you need',    'Find out who asked for the certificate and what it must say.'),
 (19, 2, 'Prepare documents',      'Gather your Citizen Card and tax number.'),
 (19, 3, 'Book your ticket',       'Choose a time slot and get your digital queue ticket.'),
 (19, 4, 'Go to the service',      'Ask for the certificate at the desk and check the data before you leave.'),

 (23, 1, 'Check what you need',    'Find out which year the certificate must cover.'),
 (23, 2, 'Prepare documents',      'Gather your Citizen Card, tax number and proof of address.'),
 (23, 3, 'Book your ticket',       'Choose a time slot and get your digital queue ticket.'),
 (23, 4, 'Go to the service',      'Ask for the certificate and check the dates before you leave.'),

 (24, 1, 'Check what you need',    'Make sure the vehicle is in your name.'),
 (24, 2, 'Prepare documents',      'Gather your Citizen Card and the vehicle document.'),
 (24, 3, 'Book your ticket',       'Choose a time slot and get your digital queue ticket.'),
 (24, 4, 'Go to the service',      'Ask for the certificate at the desk.'),

 (25, 1, 'Check requirements',     'Make sure you completed the driving lessons and have a valid medical certificate.'),
 (25, 2, 'Prepare documents',      'Gather your Citizen Card and the medical certificate.'),
 (25, 3, 'Book your ticket',       'Choose a time slot and get your digital queue ticket.'),
 (25, 4, 'Choose the exam date',   'Pick the date for the theory exam and keep the confirmation.'),

 (28, 1, 'Choose the school',      'Find out which public school is closest to your home.'),
 (28, 2, 'Prepare documents',      'Gather your Citizen Card, the birth certificate of the child and proof of address.'),
 (28, 3, 'Book your ticket',       'Choose a time slot and get your digital queue ticket.'),
 (28, 4, 'Go to the service',      'Present the documents and complete the enrolment.')
ON CONFLICT DO NOTHING;

-- No documents needed: nothing to prepare, so no guide either (the service page says what it is and where to go).
DELETE FROM guide_steps g
 WHERE NOT EXISTS (SELECT 1 FROM service_documents d WHERE d.service_id = g.service_id);

SELECT setval(pg_get_serial_sequence('institutions', 'id'), GREATEST((SELECT max(id) FROM institutions), 1));
SELECT setval(pg_get_serial_sequence('services',   'id'), GREATEST((SELECT max(id) FROM services), 1));
SELECT setval(pg_get_serial_sequence('guide_steps','id'), GREATEST((SELECT max(id) FROM guide_steps), 1));
