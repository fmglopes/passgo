-- PASS GO — migration 003: themes ("clusters") with colours, more menus (categories) and more services.
-- IDEMPOTENT, like 002: safe on every start, on a fresh database or on the live one. It only ADDS rows/columns
-- (plus a rename of category 7). Demo content is ILLUSTRATIVE, like seed.sql: it describes the type of service,
-- not the exact rules of a real office.
SET client_min_messages TO WARNING;

-- Each category belongs to one theme. The theme decides the colour of the menu, the cards and the tags.
ALTER TABLE categories ADD COLUMN IF NOT EXISTS cluster VARCHAR(20)
    CHECK (cluster IN ('identity', 'money', 'mobility', 'care', 'green'));

-- Category 7 holds the deposit-return services (R/Volta); the name now says so.
UPDATE categories SET name = 'Recycling & deposit', slug = 'recycling-deposit' WHERE id = 7 AND name = 'Environment';

INSERT INTO categories (id, name, slug) VALUES
 (8,  'Family & education',  'family-education'),
 (9,  'Business & work',     'business-work'),
 (10, 'Waste & environment', 'waste-environment')
ON CONFLICT DO NOTHING;

UPDATE categories SET cluster = 'identity' WHERE id IN (1, 5)    AND cluster IS NULL;
UPDATE categories SET cluster = 'money'    WHERE id IN (2, 3, 9) AND cluster IS NULL;
UPDATE categories SET cluster = 'mobility' WHERE id = 4          AND cluster IS NULL;
UPDATE categories SET cluster = 'care'     WHERE id IN (6, 8)    AND cluster IS NULL;
UPDATE categories SET cluster = 'green'    WHERE id IN (7, 10)   AND cluster IS NULL;

-- ------------------------------------------------------------------ documents
INSERT INTO documents (id, name, description) VALUES
 (12, 'Hospital birth declaration', 'The declaration given by the hospital or maternity ward after the birth'),
 (13, 'Vehicle registration document', 'The registration document of the vehicle')
ON CONFLICT DO NOTHING;

-- ------------------------------------------------------------------- services
-- 11-13, 15 need a booking; 14, 16, 17, 18 are walk-in services (no booking), like the machine lookup (8).
INSERT INTO services (id, institution_id, category_id, name, summary, description, estimated_minutes, requires_appointment) VALUES
 (11, 1, 8, 'Register a birth',
     'Register the birth of a child and ask for the first documents.',
     'Use this service after a child is born to register the birth. Both the declaration from the hospital and your own identification are needed. You will be told how to ask for the child''s first documents.',
     25, TRUE),
 (12, 3, 8, 'Apply for child benefit',
     'Ask for the family benefit paid for a child.',
     'Use this service to ask for the monthly benefit for a child. You will confirm the household data and receive a reference number for your request.',
     20, TRUE),
 (13, 2, 9, 'Start working as self-employed',
     'Register the start of an independent activity with the tax authority.',
     'Use this service when you start to work on your own account and need to register the activity so you can issue invoices and pay tax correctly.',
     25, TRUE),
 (14, 3, 9, 'Get your contribution statement',
     'Ask for a statement of your Social Security contributions.',
     'Use this service when an employer, a bank or another office asks you for proof of your contributions. You can walk in; no booking is needed.',
     10, FALSE),
 (15, 4, 4, 'Change the owner of a vehicle',
     'Register that a vehicle has a new owner.',
     'Use this service when you buy or sell a vehicle, so that the new owner appears in the registry. Both sides usually need to be identified.',
     20, TRUE),
 (16, 6, 6, 'Request a European Health Insurance Card',
     'Ask for the card that covers medical care during short stays in other European countries.',
     'Use this service before you travel in Europe. You can walk in during opening hours; no booking is needed.',
     10, FALSE),
 (17, 7, 10, 'Request bulky-waste collection',
     'Ask the municipality to collect furniture or large objects.',
     'Use this service to arrange the collection of large items such as furniture or appliances that do not fit in the normal bins. You can walk in or follow the steps; no booking is needed.',
     10, FALSE),
 (18, 7, 10, 'Report illegal dumping',
     'Tell the municipality about waste left in a place where it should not be.',
     'Use this service to report waste that was left in the street, in a green area or in another public place, so that it can be removed.',
     5, FALSE)
ON CONFLICT DO NOTHING;

INSERT INTO service_documents (service_id, document_id, is_required, note) VALUES
 (11, 1, TRUE,  'Your own Citizen Card.'),
 (11, 12, TRUE, 'Given by the hospital after the birth.'),
 (11, 2, FALSE, 'If the office asks for the address of the family.'),
 (12, 1, TRUE,  NULL),
 (12, 7, TRUE,  NULL),
 (12, 2, TRUE,  'Shows where the child lives.'),
 (12, 4, TRUE,  'Birth certificate of the child.'),
 (13, 1, TRUE,  NULL),
 (13, 3, TRUE,  NULL),
 (13, 7, FALSE, 'If you already have one.'),
 (14, 1, TRUE,  NULL),
 (14, 7, TRUE,  NULL),
 (15, 1, TRUE,  NULL),
 (15, 3, TRUE,  NULL),
 (15, 13, TRUE, 'The document of the vehicle you are buying or selling.'),
 (16, 1, TRUE,  NULL),
 (16, 11, TRUE, 'Your health user number.'),
 (17, 2, FALSE, 'Only if you are asked to show where you live.')
ON CONFLICT DO NOTHING;

INSERT INTO guide_steps (service_id, position, title, description) VALUES
 (11, 1, 'Check requirements',  'Confirm that you have the hospital declaration and the identification of the person registering.'),
 (11, 2, 'Prepare documents',   'Gather the documents listed for this service and tick them off in PASS GO.'),
 (11, 3, 'Book your ticket',    'Choose a time slot and get your digital queue ticket.'),
 (11, 4, 'Go to the service',   'Show your ticket and documents at the desk and complete the registration.'),
 (11, 5, 'Ask for the first documents', 'Ask which documents the child needs next and how to receive them.'),

 (12, 1, 'Check requirements',  'Check that the child lives with you and that you have the Social Security number of the child.'),
 (12, 2, 'Prepare documents',   'Gather your Citizen Card, proof of address and the birth certificate of the child.'),
 (12, 3, 'Book your ticket',    'Choose a time slot and get your digital queue ticket.'),
 (12, 4, 'Go to the service',   'Present your documents and fill in the request.'),
 (12, 5, 'Keep your reference', 'Keep the reference number you are given for any follow-up.'),

 (13, 1, 'Check requirements',  'Decide the type of activity and the date it starts.'),
 (13, 2, 'Prepare documents',   'Gather your Citizen Card and tax number.'),
 (13, 3, 'Book your ticket',    'Choose a time slot and get your digital queue ticket.'),
 (13, 4, 'Go to the service',   'Register the start of your activity at the desk.'),
 (13, 5, 'Confirm what you must pay', 'Ask when and how your first declarations and payments are due.'),

 (14, 1, 'Check what is asked',  'Find out which period and which details the office that asked you needs to see.'),
 (14, 2, 'Prepare documents',    'Bring your Citizen Card and your Social Security number.'),
 (14, 3, 'Go to the service',    'Walk in during opening hours; no booking is needed for this service.'),
 (14, 4, 'Receive your statement', 'Check the period and the details before you leave.'),

 (15, 1, 'Check requirements',  'Make sure both sides agree on the sale and have the vehicle document ready.'),
 (15, 2, 'Prepare documents',   'Gather your Citizen Card, tax number and the vehicle registration document.'),
 (15, 3, 'Book your ticket',    'Choose a time slot and get your digital queue ticket.'),
 (15, 4, 'Go to the service',   'Present your documents and confirm the new owner.'),
 (15, 5, 'Receive the updated document', 'Check the owner''s name and keep the document in the vehicle.'),

 (16, 1, 'Check requirements',  'Make sure you have your health user number and that you are travelling inside Europe.'),
 (16, 2, 'Prepare documents',   'Bring your Citizen Card and your health user number.'),
 (16, 3, 'Go to the service',   'Walk in during opening hours; no booking is needed for this service.'),
 (16, 4, 'Receive your card',   'Check the expiry date of the card and keep it with your travel documents.'),

 (17, 1, 'Check what you want to throw away', 'Large items such as furniture and appliances are accepted. Hazardous waste is not.'),
 (17, 2, 'Choose a day',         'Ask for a collection day. Keep the items out of the way and in front of your door, not blocking the street.'),
 (17, 3, 'Put the items out',    'Place them outside only on the day the municipality tells you.'),
 (17, 4, 'Keep your reference',  'Keep the reference you were given in case the items are not collected.'),

 (18, 1, 'Note the place',       'Write down the address or a clear reference of the place where the waste was left.'),
 (18, 2, 'Describe what you see', 'Say what kind of waste it is and roughly how much. A photo helps if you can take one safely.'),
 (18, 3, 'Send the report',      'Give the information to the municipality office.'),
 (18, 4, 'Keep your reference',  'Keep the reference you were given to follow the report.')
ON CONFLICT DO NOTHING;

SELECT setval(pg_get_serial_sequence('categories', 'id'), GREATEST((SELECT max(id) FROM categories), 1));
SELECT setval(pg_get_serial_sequence('services',   'id'), GREATEST((SELECT max(id) FROM services), 1));
SELECT setval(pg_get_serial_sequence('documents',  'id'), GREATEST((SELECT max(id) FROM documents), 1));
SELECT setval(pg_get_serial_sequence('guide_steps','id'), GREATEST((SELECT max(id) FROM guide_steps), 1));
