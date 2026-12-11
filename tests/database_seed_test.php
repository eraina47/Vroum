<?php

declare(strict_types=1);

use Vroum\Support\View;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');

$schemaPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql';
$schema = file_get_contents($schemaPath);
if ($schema === false) {
    throw new RuntimeException('Impossible de lire database/schema.sql.');
}
$pdo->exec($schema);

$seedPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'seed.sql';
$seedSql = file_get_contents($seedPath);
if ($seedSql === false) {
    throw new RuntimeException('Impossible de lire database/seed.sql.');
}
$password = 'test-seed-password';
$passwordHash = password_hash($password, PASSWORD_DEFAULT);
if ($passwordHash === false || substr_count($seedSql, '__VROUM_SEED_PASSWORD_HASH__') === 0) {
    throw new RuntimeException('Le hash de test ou le marqueur du seed est invalide.');
}
$seedSql = str_replace('__VROUM_SEED_PASSWORD_HASH__', $pdo->quote($passwordHash), $seedSql);
$pdo->exec($seedSql);
$pdo->exec($seedSql);

$vehicles = $pdo->query(
    'SELECT id, brand, model, image_path FROM product ORDER BY id'
)->fetchAll();
$customers = (int) $pdo->query(
    "SELECT COUNT(*) FROM customer WHERE email LIKE '%example.test'"
)->fetchColumn();
$users = $pdo->query(
    'SELECT email, role, password_hash FROM "user" ORDER BY email'
)->fetchAll();
$reservations = $pdo->query(
    'SELECT status, pickup_date, return_date FROM "order" WHERE reference LIKE \'DEMO-%\' ORDER BY reference'
)->fetchAll();
$reservationLines = (int) $pdo->query(
    'SELECT COUNT(*) FROM order_line ol
     JOIN "order" o ON o.id = ol.order_id
     WHERE o.reference LIKE \'DEMO-%\''
)->fetchColumn();
$expectedImages = [];
for ($id = 1; $id <= 12; $id++) {
    $expectedImages[] = '/images/cars/' . $id . '.png';
}
$expectedVehicleNames = [
    'Renault Clio',
    'Peugeot 508',
    'Toyota RAV4',
    'Dacia Duster',
    'Citroën SpaceTourer',
    'Renault Trafic',
    'Peugeot 208',
    'Volkswagen Passat',
    'Hyundai Tucson',
    'Jeep Renegade',
    'Ford Tourneo Custom',
    'Peugeot Expert',
];

$reservationStatusCounts = array_count_values(array_column($reservations, 'status'));
$categoryNames = $pdo->query('SELECT name FROM category ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$today = (string) $pdo->query("SELECT date('now')")->fetchColumn();
$reservationDatesValid = count(array_filter(
    $reservations,
    static function (array $reservation) use ($today): bool {
        return match ($reservation['status']) {
            'terminee' => $reservation['return_date'] < $today,
            'en_cours' => $reservation['pickup_date'] <= $today && $reservation['return_date'] > $today,
            'confirmee', 'en_attente' => $reservation['pickup_date'] > $today,
            default => false,
        };
    }
)) === 10;
if (
    $categoryNames !== ['Citadine', 'Berline', 'SUV', '4x4', 'Minibus', 'Utilitaire']
    || count($vehicles) !== 12
    || array_column($vehicles, 'id') !== range(1, 12)
    || array_column($vehicles, 'image_path') !== $expectedImages
    || array_map(
        static fn (array $vehicle): string => $vehicle['brand'] . ' ' . $vehicle['model'],
        $vehicles
    ) !== $expectedVehicleNames
    || $customers !== 6
    || count($users) !== 4
    || array_column($users, 'role') !== ['administrateur', 'utilisateur', 'gestionnaire', 'visiteur']
    || array_filter(
        $users,
        static fn (array $user): bool => !password_verify($password, $user['password_hash'])
    ) !== []
    || count($reservations) !== 10
    || ($reservationStatusCounts['terminee'] ?? 0) !== 4
    || ($reservationStatusCounts['en_cours'] ?? 0) !== 2
    || ($reservationStatusCounts['confirmee'] ?? 0) !== 3
    || ($reservationStatusCounts['en_attente'] ?? 0) !== 1
    || !$reservationDatesValid
    || $reservationLines !== 10
    || $pdo->query('PRAGMA foreign_key_check')->fetchAll() !== []
) {
    throw new RuntimeException(
        'Résultat inattendu du seed : ' . json_encode([
            'categories' => $pdo->query('SELECT COUNT(*) FROM category')->fetchColumn(),
            'vehicles' => $vehicles,
            'customers' => $customers,
            'users' => array_map(static fn (array $user): array => [
                'email' => $user['email'],
                'role' => $user['role'],
                'password_valid' => password_verify($password, $user['password_hash']),
            ], $users),
            'reservations' => $reservations,
            'reservation_status_counts' => $reservationStatusCounts,
            'reservation_lines' => $reservationLines,
            'foreign_keys' => $pdo->query('PRAGMA foreign_key_check')->fetchAll(),
        ], JSON_UNESCAPED_UNICODE)
    );
}

$imageDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR
    . 'images' . DIRECTORY_SEPARATOR . 'cars';
if (
    !is_file($imageDirectory . DIRECTORY_SEPARATOR . 'placeholder.png')
    || View::productImage(['image_path' => '/images/cars/1.png']) !== '/images/cars/placeholder.png'
) {
    throw new RuntimeException('Le placeholder de véhicule est absent ou le fallback ne fonctionne pas.');
}

$client = $pdo->query(
    'SELECT u.role, u.email_verified_at, o.status
     FROM "user" u
     JOIN customer c ON c.user_id = u.id
     JOIN "order" o ON o.customer_id = c.id
     WHERE u.email = \'client@example.test\'
     ORDER BY o.pickup_date'
)->fetchAll();
if (
    array_column($client, 'status') !== ['terminee', 'confirmee']
    || $client[0]['role'] !== 'utilisateur'
    || $client[0]['email_verified_at'] === null
) {
    throw new RuntimeException('Le compte client de démonstration est incorrect.');
}
for ($id = 1; $id <= 12; $id++) {
    if (View::vehicleImagePath($id, '/images/cars/' . $id . '.png') !== '/images/cars/' . $id . '.png') {
        throw new RuntimeException('Photo manquante pour le véhicule ' . $id . '.');
    }
}
if (View::vehicleImagePath(999, '/images/cars/999.png') !== '/images/cars/placeholder.png') {
    throw new RuntimeException('Une photo manquante doit afficher le placeholder.');
}

echo "Seed des véhicules, comptes, réservations et placeholder validé.\n";
