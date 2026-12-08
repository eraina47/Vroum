<<<<<<< HEAD
-- Executed by seed.php, which replaces the password hash token securely.
BEGIN IMMEDIATE;

INSERT INTO "user" (display_name, email, password_hash, role)
VALUES
    ('Administrateur de démonstration', 'admin@example.test', __VROUM_SEED_PASSWORD_HASH__, 'administrateur'),
    ('Gestionnaire de démonstration', 'manager@example.test', __VROUM_SEED_PASSWORD_HASH__, 'gestionnaire'),
    ('Visiteur de démonstration', 'visitor@example.test', __VROUM_SEED_PASSWORD_HASH__, 'visiteur')
ON CONFLICT (email) DO NOTHING;

INSERT INTO customer (name, email, phone, address)
SELECT 'Atelier du Centre', 'contact@atelier-centre.example.test', '0100000001', '12 rue Centrale'
WHERE NOT EXISTS (SELECT 1 FROM customer WHERE email = 'contact@atelier-centre.example.test');
INSERT INTO customer (name, email, phone, address)
SELECT 'Garage des Lilas', 'contact@garage-lilas.example.test', '0100000002', '8 avenue des Lilas'
WHERE NOT EXISTS (SELECT 1 FROM customer WHERE email = 'contact@garage-lilas.example.test');
INSERT INTO customer (name, email, phone, address)
SELECT 'Maison Horizon', 'contact@maison-horizon.example.test', '0100000003', '4 place de la Gare'
WHERE NOT EXISTS (SELECT 1 FROM customer WHERE email = 'contact@maison-horizon.example.test');
INSERT INTO customer (name, email, phone, address)
SELECT 'Studio Rivage', 'contact@studio-rivage.example.test', '0100000004', '29 boulevard du Port'
WHERE NOT EXISTS (SELECT 1 FROM customer WHERE email = 'contact@studio-rivage.example.test');
INSERT INTO customer (name, email, phone, address)
SELECT 'Comptoir Nord', 'contact@comptoir-nord.example.test', '0100000005', '3 rue du Marché'
WHERE NOT EXISTS (SELECT 1 FROM customer WHERE email = 'contact@comptoir-nord.example.test');

INSERT INTO category (id, name, description)
VALUES
    (1, 'Citadine', 'Véhicules compacts adaptés aux déplacements urbains.'),
    (2, 'Berline', 'Véhicules confortables pour les trajets quotidiens et longs.'),
    (3, 'SUV', 'Véhicules polyvalents et spacieux.'),
    (4, '4x4', 'Véhicules à quatre roues motrices.'),
    (5, 'Minibus', 'Véhicules avec plusieurs places passagers.'),
    (6, 'Utilitaire', 'Véhicules adaptés au transport de matériel.')
ON CONFLICT (id) DO UPDATE SET
    name = excluded.name,
    description = excluded.description;

INSERT INTO product (
    id, category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
    air_conditioning, price_per_day, deposit_amount, image_path, status, plate_number, description
)
VALUES
    (1, 1, 'Renault', 'Clio', 2023, 5, 'manuelle', 'essence', 5, 2, 1, 4900, 30000, '/images/cars/1.png', 'disponible', 'DEMO-AA-001', 'Citadine compacte.'),
    (2, 2, 'Peugeot', '508', 2022, 5, 'automatique', 'hybride', 5, 3, 1, 7900, 50000, '/images/cars/2.png', 'disponible', 'DEMO-BB-002', 'Berline confortable.'),
    (3, 3, 'Toyota', 'RAV4', 2024, 5, 'automatique', 'hybride', 5, 4, 1, 9900, 60000, '/images/cars/3.png', 'disponible', 'DEMO-CC-003', 'SUV polyvalent.'),
    (4, 4, 'Dacia', 'Duster', 2021, 5, 'manuelle', 'diesel', 5, 4, 1, 8500, 50000, '/images/cars/4.png', 'disponible', 'DEMO-DD-004', 'Véhicule tout-terrain.'),
    (5, 5, 'Citroën', 'SpaceTourer', 2022, 8, 'manuelle', 'diesel', 5, 6, 1, 12900, 80000, '/images/cars/5.png', 'disponible', 'DEMO-EE-005', 'Minibus huit places.'),
    (6, 6, 'Renault', 'Trafic', 2020, 3, 'manuelle', 'diesel', 4, 10, 1, 10900, 70000, '/images/cars/6.png', 'disponible', 'DEMO-FF-006', 'Utilitaire grand volume.'),
    (7, 1, 'Peugeot', '208', 2024, 5, 'automatique', 'essence', 5, 2, 1, 5500, 35000, '/images/cars/7.png', 'disponible', 'DEMO-AA-007', 'Citadine récente et économique.'),
    (8, 1, 'Toyota', 'Yaris', 2022, 5, 'automatique', 'hybride', 5, 2, 1, 5900, 35000, '/images/cars/8.png', 'disponible', 'DEMO-AA-008', 'Citadine hybride.'),
    (9, 2, 'Renault', 'Megane', 2021, 5, 'manuelle', 'diesel', 5, 3, 1, 7200, 45000, '/images/cars/9.png', 'disponible', 'DEMO-BB-009', 'Berline polyvalente.'),
    (10, 2, 'Tesla', 'Model 3', 2024, 5, 'automatique', 'électrique', 4, 3, 1, 11900, 80000, '/images/cars/10.png', 'disponible', 'DEMO-BB-010', 'Berline électrique.'),
    (11, 3, 'Peugeot', '3008', 2023, 5, 'automatique', 'diesel', 5, 4, 1, 9500, 60000, '/images/cars/11.png', 'disponible', 'DEMO-CC-011', 'SUV spacieux.'),
    (12, 4, 'Jeep', 'Wrangler', 2023, 5, 'automatique', 'essence', 5, 4, 1, 13900, 90000, '/images/cars/12.png', 'disponible', 'DEMO-DD-012', '4x4 tout-terrain.')
=======
INSERT INTO customer (name, email, phone, address)
SELECT seed.name, seed.email, seed.phone, seed.address
FROM (
    SELECT 'Atelier du Centre' AS name, 'contact@atelier-centre.example.test' AS email, '0100000001' AS phone, '12 rue Centrale' AS address UNION ALL
    SELECT 'Garage des Lilas', 'contact@garage-lilas.example.test', '0100000002', '8 avenue des Lilas' UNION ALL
    SELECT 'Maison Horizon', 'contact@maison-horizon.example.test', '0100000003', '4 place de la Gare' UNION ALL
    SELECT 'Studio Rivage', 'contact@studio-rivage.example.test', '0100000004', '29 boulevard du Port' UNION ALL
    SELECT 'Comptoir Nord', 'contact@comptoir-nord.example.test', '0100000005', '3 rue du Marché'
) AS seed
WHERE NOT EXISTS (
    SELECT 1 FROM customer WHERE customer.email = seed.email
);

INSERT INTO category (name, description)
VALUES
    ('Citadine', 'Véhicules compacts adaptés aux déplacements urbains.'),
    ('Berline', 'Véhicules confortables pour les trajets quotidiens et longs.'),
    ('SUV', 'Véhicules polyvalents et spacieux.'),
    ('4x4', 'Véhicules à quatre roues motrices.'),
    ('Minibus', 'Véhicules avec plusieurs places passagers.'),
    ('Utilitaire', 'Véhicules adaptés au transport de matériel.')
ON CONFLICT (name) DO UPDATE SET description = excluded.description;

INSERT INTO product
    (id, category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
     air_conditioning, price_per_day, deposit_amount, image_path, status, plate_number, description)
VALUES
    (1, (SELECT id FROM category WHERE name = 'Citadine'), 'Renault', 'Clio', 2023, 5, 'manuelle', 'essence', 5, 2, 1, 4900, 30000, '/images/cars/1.png', 'disponible', 'DEMO-AA-001', 'Citadine compacte.'),
    (2, (SELECT id FROM category WHERE name = 'Berline'), 'Peugeot', '508', 2022, 5, 'automatique', 'hybride', 5, 3, 1, 7900, 50000, '/images/cars/2.png', 'disponible', 'DEMO-BB-002', 'Berline confortable.'),
    (3, (SELECT id FROM category WHERE name = 'SUV'), 'Toyota', 'RAV4', 2024, 5, 'automatique', 'hybride', 5, 4, 1, 9900, 60000, '/images/cars/3.png', 'disponible', 'DEMO-CC-003', 'SUV polyvalent.'),
    (4, (SELECT id FROM category WHERE name = '4x4'), 'Dacia', 'Duster', 2021, 5, 'manuelle', 'diesel', 5, 4, 1, 8500, 50000, '/images/cars/4.png', 'disponible', 'DEMO-DD-004', 'Véhicule tout-terrain.'),
    (5, (SELECT id FROM category WHERE name = 'Minibus'), 'Citroën', 'SpaceTourer', 2022, 8, 'manuelle', 'diesel', 5, 6, 1, 12900, 80000, '/images/cars/5.png', 'disponible', 'DEMO-EE-005', 'Minibus huit places.'),
    (6, (SELECT id FROM category WHERE name = 'Utilitaire'), 'Renault', 'Trafic', 2020, 3, 'manuelle', 'diesel', 4, 10, 1, 10900, 70000, '/images/cars/6.png', 'disponible', 'DEMO-FF-006', 'Utilitaire grand volume.'),
    (7, (SELECT id FROM category WHERE name = 'Citadine'), 'Peugeot', '208', 2023, 5, 'manuelle', 'essence', 5, 2, 1, 5200, 30000, '/images/cars/7.png', 'disponible', 'DEMO-GG-007', 'Citadine agile et économique.'),
    (8, (SELECT id FROM category WHERE name = 'Berline'), 'Volkswagen', 'Passat', 2022, 5, 'automatique', 'diesel', 4, 4, 1, 8200, 55000, '/images/cars/8.png', 'disponible', 'DEMO-HH-008', 'Berline spacieuse pour les longs trajets.'),
    (9, (SELECT id FROM category WHERE name = 'SUV'), 'Hyundai', 'Tucson', 2024, 5, 'automatique', 'hybride', 5, 4, 1, 9500, 60000, '/images/cars/9.png', 'disponible', 'DEMO-II-009', 'SUV hybride polyvalent.'),
    (10, (SELECT id FROM category WHERE name = '4x4'), 'Jeep', 'Renegade', 2022, 5, 'automatique', 'essence', 5, 3, 1, 8900, 55000, '/images/cars/10.png', 'disponible', 'DEMO-JJ-010', '4x4 compact prêt pour la route.'),
    (11, (SELECT id FROM category WHERE name = 'Minibus'), 'Ford', 'Tourneo Custom', 2023, 9, 'manuelle', 'diesel', 5, 7, 1, 13900, 85000, '/images/cars/11.png', 'disponible', 'DEMO-KK-011', 'Minibus neuf places.'),
    (12, (SELECT id FROM category WHERE name = 'Utilitaire'), 'Peugeot', 'Expert', 2021, 3, 'manuelle', 'diesel', 4, 9, 1, 10500, 70000, '/images/cars/12.png', 'disponible', 'DEMO-LL-012', 'Utilitaire adapté au transport de matériel.')
>>>>>>> 59368cb9a768e0a1fc6fffcf6127551e12ba403c
ON CONFLICT (id) DO UPDATE SET
    category_id = excluded.category_id,
    brand = excluded.brand,
    model = excluded.model,
    year = excluded.year,
    seats = excluded.seats,
    transmission = excluded.transmission,
    fuel = excluded.fuel,
    doors = excluded.doors,
    luggage = excluded.luggage,
    air_conditioning = excluded.air_conditioning,
    price_per_day = excluded.price_per_day,
    deposit_amount = excluded.deposit_amount,
    image_path = excluded.image_path,
    status = excluded.status,
    plate_number = excluded.plate_number,
    description = excluded.description;

<<<<<<< HEAD
INSERT INTO "order" (
    reference, customer_id, status, pickup_date, return_date, pickup_location, return_location, ordered_at
)
VALUES
    ('DEMO-0001', (SELECT id FROM customer WHERE email = 'contact@atelier-centre.example.test'), 'terminee', date('now', '-30 days'), date('now', '-27 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-30 days')),
    ('DEMO-0002', (SELECT id FROM customer WHERE email = 'contact@garage-lilas.example.test'), 'terminee', date('now', '-20 days'), date('now', '-18 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-20 days')),
    ('DEMO-0003', (SELECT id FROM customer WHERE email = 'contact@maison-horizon.example.test'), 'terminee', date('now', '-10 days'), date('now', '-8 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-10 days')),
    ('DEMO-0004', (SELECT id FROM customer WHERE email = 'contact@studio-rivage.example.test'), 'en_cours', date('now', '-1 day'), date('now', '+3 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-1 day')),
    ('DEMO-0005', (SELECT id FROM customer WHERE email = 'contact@comptoir-nord.example.test'), 'en_cours', date('now'), date('now', '+4 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('DEMO-0006', (SELECT id FROM customer WHERE email = 'contact@atelier-centre.example.test'), 'confirmee', date('now', '+3 days'), date('now', '+6 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('DEMO-0007', (SELECT id FROM customer WHERE email = 'contact@garage-lilas.example.test'), 'en_attente', date('now', '+7 days'), date('now', '+10 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('DEMO-0008', (SELECT id FROM customer WHERE email = 'contact@studio-rivage.example.test'), 'confirmee', date('now', '+5 days'), date('now', '+8 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
=======
INSERT INTO "order"
    (reference, customer_id, status, pickup_date, return_date, pickup_location, return_location, ordered_at)
VALUES
    ('DEMO-0001', (SELECT id FROM customer WHERE email = 'contact@atelier-centre.example.test'), 'terminee', date('now', '-20 days'), date('now', '-17 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-21 days')),
    ('DEMO-0002', (SELECT id FROM customer WHERE email = 'contact@garage-lilas.example.test'), 'terminee', date('now', '-15 days'), date('now', '-12 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-16 days')),
    ('DEMO-0003', (SELECT id FROM customer WHERE email = 'contact@studio-rivage.example.test'), 'en_cours', date('now', '-1 day'), date('now', '+2 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-2 days')),
    ('DEMO-0004', (SELECT id FROM customer WHERE email = 'contact@maison-horizon.example.test'), 'en_cours', date('now', '-2 days'), date('now', '+1 day'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-3 days')),
    ('DEMO-0005', (SELECT id FROM customer WHERE email = 'contact@comptoir-nord.example.test'), 'confirmee', date('now', '+2 days'), date('now', '+5 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('DEMO-0006', (SELECT id FROM customer WHERE email = 'contact@atelier-centre.example.test'), 'en_attente', date('now', '+4 days'), date('now', '+7 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('DEMO-0007', (SELECT id FROM customer WHERE email = 'contact@garage-lilas.example.test'), 'confirmee', date('now', '+10 days'), date('now', '+12 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('DEMO-0008', (SELECT id FROM customer WHERE email = 'contact@studio-rivage.example.test'), 'terminee', date('now', '-8 days'), date('now', '-6 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-9 days'))
>>>>>>> 59368cb9a768e0a1fc6fffcf6127551e12ba403c
ON CONFLICT (reference) DO UPDATE SET
    customer_id = excluded.customer_id,
    status = excluded.status,
    pickup_date = excluded.pickup_date,
    return_date = excluded.return_date,
    pickup_location = excluded.pickup_location,
    return_location = excluded.return_location,
    ordered_at = excluded.ordered_at;

INSERT INTO order_line (order_id, product_id, product_name_snapshot, quantity, unit_price_cents)
SELECT o.id, p.id, p.brand || ' ' || p.model, 1, p.price_per_day
FROM (
<<<<<<< HEAD
    SELECT 'DEMO-0001' AS reference, 1 AS product_id
    UNION ALL SELECT 'DEMO-0002', 2
    UNION ALL SELECT 'DEMO-0003', 3
    UNION ALL SELECT 'DEMO-0004', 4
    UNION ALL SELECT 'DEMO-0005', 5
    UNION ALL SELECT 'DEMO-0006', 7
    UNION ALL SELECT 'DEMO-0007', 8
    UNION ALL SELECT 'DEMO-0008', 9
) AS demo_order_line
JOIN "order" o ON o.reference = demo_order_line.reference
JOIN product p ON p.id = demo_order_line.product_id
WHERE NOT EXISTS (
    SELECT 1 FROM order_line existing
    WHERE existing.order_id = o.id AND existing.product_id = p.id
);

COMMIT;
=======
    SELECT 'DEMO-0001' AS reference, 1 AS product_id UNION ALL
    SELECT 'DEMO-0002', 2 UNION ALL
    SELECT 'DEMO-0003', 3 UNION ALL
    SELECT 'DEMO-0004', 4 UNION ALL
    SELECT 'DEMO-0005', 5 UNION ALL
    SELECT 'DEMO-0006', 6 UNION ALL
    SELECT 'DEMO-0007', 7 UNION ALL
    SELECT 'DEMO-0008', 8
) AS reservations
JOIN "order" AS o ON o.reference = reservations.reference
JOIN product AS p ON p.id = reservations.product_id
ON CONFLICT (order_id, product_id) DO UPDATE SET
    product_name_snapshot = excluded.product_name_snapshot,
    quantity = excluded.quantity,
    unit_price_cents = excluded.unit_price_cents;
>>>>>>> 59368cb9a768e0a1fc6fffcf6127551e12ba403c
