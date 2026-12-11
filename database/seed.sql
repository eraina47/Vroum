-- Executed by seed.php, which replaces the password hash token securely.
BEGIN IMMEDIATE;

INSERT INTO "user" (display_name, email, password_hash, role)
VALUES
    ('Administrateur de démonstration', 'admin@example.test', __VROUM_SEED_PASSWORD_HASH__, 'administrateur'),
    ('Gestionnaire de démonstration', 'manager@example.test', __VROUM_SEED_PASSWORD_HASH__, 'gestionnaire'),
    ('Visiteur de démonstration', 'visitor@example.test', __VROUM_SEED_PASSWORD_HASH__, 'visiteur'),
    ('Client de démonstration', 'client@example.test', __VROUM_SEED_PASSWORD_HASH__, 'utilisateur')
ON CONFLICT (email) DO NOTHING;

UPDATE "user" SET email_verified_at = strftime('%Y-%m-%dT%H:%M:%fZ', 'now')
WHERE email IN ('admin@example.test', 'manager@example.test', 'visitor@example.test', 'client@example.test');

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

INSERT INTO customer (user_id, name, email, phone, address)
SELECT id, 'Client de démonstration', email, '0340000000', 'Antananarivo'
FROM "user"
WHERE email = 'client@example.test'
  AND NOT EXISTS (SELECT 1 FROM customer WHERE email = 'client@example.test');
UPDATE customer SET user_id = (SELECT id FROM "user" WHERE email = 'client@example.test')
WHERE email = 'client@example.test';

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
    (1, 1, 'Renault', 'Clio', 2023, 5, 'manuelle', 'essence', 5, 2, 1, 120000, 600000, '/images/cars/1.png', 'disponible', 'DEMO-AA-001', 'Citadine compacte.'),
    (2, 2, 'Peugeot', '508', 2022, 5, 'automatique', 'hybride', 5, 3, 1, 180000, 1000000, '/images/cars/2.png', 'disponible', 'DEMO-BB-002', 'Berline confortable.'),
    (3, 3, 'Toyota', 'RAV4', 2024, 5, 'automatique', 'hybride', 5, 4, 1, 250000, 1500000, '/images/cars/3.png', 'disponible', 'DEMO-CC-003', 'SUV polyvalent.'),
    (4, 4, 'Dacia', 'Duster', 2021, 5, 'manuelle', 'diesel', 5, 4, 1, 200000, 1200000, '/images/cars/4.png', 'disponible', 'DEMO-DD-004', 'Véhicule tout-terrain.'),
    (5, 5, 'Citroën', 'SpaceTourer', 2022, 8, 'manuelle', 'diesel', 5, 6, 1, 300000, 2000000, '/images/cars/5.png', 'disponible', 'DEMO-EE-005', 'Minibus huit places.'),
    (6, 6, 'Renault', 'Trafic', 2020, 3, 'manuelle', 'diesel', 4, 10, 1, 260000, 1800000, '/images/cars/6.png', 'disponible', 'DEMO-FF-006', 'Utilitaire grand volume.'),
    (7, 1, 'Peugeot', '208', 2024, 5, 'automatique', 'essence', 5, 2, 1, 130000, 700000, '/images/cars/7.png', 'disponible', 'DEMO-AA-007', 'Citadine récente et économique.'),
    (8, 2, 'Volkswagen', 'Passat', 2022, 5, 'automatique', 'hybride', 5, 2, 1, 160000, 800000, '/images/cars/8.png', 'disponible', 'DEMO-AA-008', 'Berline confortable.'),
    (9, 3, 'Hyundai', 'Tucson', 2021, 5, 'manuelle', 'diesel', 5, 3, 1, 220000, 1100000, '/images/cars/9.png', 'disponible', 'DEMO-BB-009', 'SUV polyvalent.'),
    (10, 4, 'Jeep', 'Renegade', 2024, 5, 'automatique', 'essence', 4, 3, 1, 280000, 1900000, '/images/cars/10.png', 'disponible', 'DEMO-BB-010', '4x4 compact.'),
    (11, 5, 'Ford', 'Tourneo Custom', 2023, 5, 'automatique', 'diesel', 5, 4, 1, 240000, 1500000, '/images/cars/11.png', 'disponible', 'DEMO-CC-011', 'Véhicule spacieux pour les passagers.'),
    (12, 6, 'Peugeot', 'Expert', 2023, 5, 'automatique', 'essence', 5, 4, 1, 320000, 2200000, '/images/cars/12.png', 'disponible', 'DEMO-DD-012', 'Véhicule utilitaire.')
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
    ('DEMO-0008', (SELECT id FROM customer WHERE email = 'contact@studio-rivage.example.test'), 'confirmee', date('now', '+5 days'), date('now', '+8 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('DEMO-0009', (SELECT id FROM customer WHERE email = 'client@example.test'), 'terminee', date('now', '-45 days'), date('now', '-42 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now', '-45 days')),
    ('DEMO-0010', (SELECT id FROM customer WHERE email = 'client@example.test'), 'confirmee', date('now', '+12 days'), date('now', '+15 days'), 'Agence centrale', 'Agence centrale', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
ON CONFLICT (reference) DO UPDATE SET
    customer_id = excluded.customer_id,
    status = excluded.status,
    pickup_date = excluded.pickup_date,
    return_date = excluded.return_date,
    pickup_location = excluded.pickup_location,
    return_location = excluded.return_location,
    ordered_at = excluded.ordered_at;

INSERT INTO order_line (order_id, product_id, product_name_snapshot, quantity, unit_price_ariary)
SELECT o.id, p.id, p.brand || ' ' || p.model, 1, p.price_per_day
FROM (
    SELECT 'DEMO-0001' AS reference, 1 AS product_id
    UNION ALL SELECT 'DEMO-0002', 2
    UNION ALL SELECT 'DEMO-0003', 3
    UNION ALL SELECT 'DEMO-0004', 4
    UNION ALL SELECT 'DEMO-0005', 5
    UNION ALL SELECT 'DEMO-0006', 7
    UNION ALL SELECT 'DEMO-0007', 8
    UNION ALL SELECT 'DEMO-0008', 9
    UNION ALL SELECT 'DEMO-0009', 11
    UNION ALL SELECT 'DEMO-0010', 12
) AS demo_order_line
JOIN "order" o ON o.reference = demo_order_line.reference
JOIN product p ON p.id = demo_order_line.product_id
WHERE NOT EXISTS (
    SELECT 1 FROM order_line existing
    WHERE existing.order_id = o.id AND existing.product_id = p.id
);

-- Les réservations de démonstration reprennent les prix en Ariary.
UPDATE order_line
SET unit_price_ariary = (SELECT price_per_day FROM product WHERE product.id = order_line.product_id)
WHERE order_id IN (SELECT id FROM "order" WHERE reference LIKE 'DEMO-%');

COMMIT;
