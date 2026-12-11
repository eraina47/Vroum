<?php

declare(strict_types=1);

use Vroum\Services\AvailabilityService;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$schema = file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
if ($schema === false) {
    throw new RuntimeException('Impossible de lire database/schema.sql.');
}
$pdo->exec($schema);
$pdo->exec("INSERT INTO customer (name) VALUES ('Client disponibilité')");
$customerId = (int) $pdo->lastInsertId();

$insertProduct = $pdo->prepare(
    'INSERT INTO product (category_id, brand, model, price_per_day, deposit_amount, status, plate_number)
     VALUES (1, \'Marque\', \'Modèle\', 5000, 0, :status, :plate_number)'
);
$createProduct = static function (string $plateNumber, string $status = 'disponible', ?string $deletedAt = null) use (
    $insertProduct,
    $pdo
): int {
    $insertProduct->execute([':status' => $status, ':plate_number' => $plateNumber]);
    $productId = (int) $pdo->lastInsertId();
    if ($deletedAt !== null) {
        $pdo->prepare('UPDATE product SET supprime_le = :deleted_at WHERE id = :id')->execute([
            ':deleted_at' => $deletedAt,
            ':id' => $productId,
        ]);
    }

    return $productId;
};
$insertOrder = $pdo->prepare(
    'INSERT INTO "order"
        (reference, customer_id, status, pickup_date, return_date, pickup_location, return_location)
     VALUES (:reference, :customer_id, :status, :pickup_date, :return_date, \'Agence\', \'Agence\')'
);
$insertOrderLine = $pdo->prepare(
    'INSERT INTO order_line (order_id, product_id, product_name_snapshot, quantity, unit_price_ariary)
     VALUES (:order_id, :product_id, \'Marque Modèle\', 1, 5000)'
);
$createReservation = static function (
    int $productId,
    string $reference,
    string $status,
    string $pickupDate,
    string $returnDate,
    bool $deleted = false
) use ($insertOrder, $insertOrderLine, $customerId, $pdo): void {
    $insertOrder->execute([
        ':reference' => $reference,
        ':customer_id' => $customerId,
        ':status' => $status,
        ':pickup_date' => $pickupDate,
        ':return_date' => $returnDate,
    ]);
    $orderId = (int) $pdo->lastInsertId();
    $insertOrderLine->execute([':order_id' => $orderId, ':product_id' => $productId]);
    if ($deleted) {
        $pdo->prepare('UPDATE "order" SET supprime_le = \'2027-01-01\' WHERE id = :id')
            ->execute([':id' => $orderId]);
    }
};

$service = new AvailabilityService($pdo);
$reservedCarId = $createProduct('AVAIL-001');
$createReservation($reservedCarId, 'AVAIL-ORDER-001', 'en_attente', '2027-06-10', '2027-06-15');
$createReservation($reservedCarId, 'AVAIL-ORDER-002', 'confirmee', '2027-06-20', '2027-06-25');
$createReservation($reservedCarId, 'AVAIL-ORDER-003', 'en_cours', '2027-06-30', '2027-07-05');
$createReservation($reservedCarId, 'AVAIL-ORDER-004', 'terminee', '2027-07-10', '2027-07-12');
$createReservation($reservedCarId, 'AVAIL-ORDER-005', 'annulee', '2027-07-15', '2027-07-17');
$createReservation($reservedCarId, 'AVAIL-ORDER-006', 'confirmee', '2027-07-20', '2027-07-22', true);

if (
    $service->isAvailable($reservedCarId, '2027-06-14', '2027-06-17')
    || $service->isAvailable($reservedCarId, '2027-06-05', '2027-06-10')
    || $service->isAvailable($reservedCarId, '2027-06-15', '2027-06-20')
    || $service->isAvailable($reservedCarId, '2028-06-20', '2028-06-21')
    || $service->isAvailable($reservedCarId, '2027-06-30', '2027-07-01')
) {
    throw new RuntimeException('Une réservation confirmée ou en cours ne bloque pas globalement le véhicule.');
}

$pendingCarId = $createProduct('AVAIL-006');
$createReservation($pendingCarId, 'AVAIL-ORDER-009', 'en_attente', '2027-06-10', '2027-06-15');
if (
    $service->isAvailable($pendingCarId, '2027-06-14', '2027-06-17')
    || $service->isAvailable($pendingCarId, '2027-06-10', '2027-06-15')
    || !$service->isAvailable($pendingCarId, '2027-06-05', '2027-06-10')
    || !$service->isAvailable($pendingCarId, '2027-06-15', '2027-06-20')
) {
    throw new RuntimeException('La disponibilité par dates des réservations en attente est incorrecte.');
}

$maintenanceCarId = $createProduct('AVAIL-002', 'maintenance');
$deletedCarId = $createProduct('AVAIL-003', 'disponible', '2027-01-01');
$availableCarId = $createProduct('AVAIL-004');
if (
    $service->isAvailable($maintenanceCarId, '2027-06-01', '2027-06-02')
    || $service->isAvailable($deletedCarId, '2027-06-01', '2027-06-02')
    || !$service->isAvailable($availableCarId, '2027-06-01', '2027-06-02')
    || $service->getAvailabilityMessage($availableCarId) !== "Disponible aujourd'hui"
) {
    throw new RuntimeException('Le statut ou la suppression logique du véhicule est ignoré.');
}

$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$yesterday = $today->modify('-1 day')->format('Y-m-d');
$tomorrow = $today->modify('+1 day')->format('Y-m-d');
$threeDaysFromToday = $today->modify('+3 days')->format('Y-m-d');
$returningCarId = $createProduct('AVAIL-005');
$createReservation($returningCarId, 'AVAIL-ORDER-007', 'en_attente', $yesterday, $tomorrow);
$createReservation($returningCarId, 'AVAIL-ORDER-008', 'en_attente', $tomorrow, $threeDaysFromToday);
$expectedReturnMessage = 'Disponible à partir du '
    . $today->modify('+3 days')->format('d/m/Y');
if (
    $service->isAvailableToday($returningCarId)
    || $service->getNextAvailableDate($returningCarId) !== $threeDaysFromToday
    || $service->getAvailabilityMessage($returningCarId) !== $expectedReturnMessage
    || $service->getNextAvailableDate(9999) !== null
    || $service->getAvailabilityMessage($maintenanceCarId) !== 'Indisponible'
) {
    throw new RuntimeException('La disponibilité du jour ou la prochaine date disponible est incorrecte.');
}

$invalidRangeRejected = false;
try {
    $service->isAvailable($availableCarId, '2027-02-02', '2027-02-01');
} catch (InvalidArgumentException) {
    $invalidRangeRejected = true;
}
if (!$invalidRangeRejected) {
    throw new RuntimeException('Une période inversée a été acceptée.');
}

echo "Tests de disponibilité des véhicules réussis.\n";
