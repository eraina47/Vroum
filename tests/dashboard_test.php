<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;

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

$users = new UserRepository($pdo);
$hash = password_hash('dashboard-test-password', PASSWORD_DEFAULT);
$users->create('Locataire A', 'dashboard-a@example.test', $hash);
$users->create('Locataire B', 'dashboard-b@example.test', $hash);
$userA = $users->findByEmail('dashboard-a@example.test');
$userB = $users->findByEmail('dashboard-b@example.test');
if ($userA === null || $userB === null) {
    throw new RuntimeException('Les utilisateurs de test sont introuvables.');
}

$insertCustomer = $pdo->prepare(
    'INSERT INTO customer (name, email, user_id)
     VALUES (:name, :email, :user_id)'
);
$customers = [];
foreach ([$userA, $userB] as $index => $user) {
    $insertCustomer->execute([
        ':name' => 'Client dashboard ' . $index,
        ':email' => 'customer-dashboard-' . $index . '@example.test',
        ':user_id' => $user['id'],
    ]);
    $customers[(int) $user['id']] = (int) $pdo->lastInsertId();
}
$insertCustomer->execute([
    ':name' => 'Client supprimé dashboard',
    ':email' => 'deleted-customer-dashboard@example.test',
    ':user_id' => $userA['id'],
]);
$deletedCustomerId = (int) $pdo->lastInsertId();

$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$insertOrder = $pdo->prepare(
    'INSERT INTO "order"
        (reference, customer_id, status, pickup_date, return_date,
         pickup_location, return_location, ordered_at, total_ariary, supprime_le)
     VALUES
        (:reference, :customer_id, :status, :pickup_date, :return_date,
         :pickup_location, :return_location, :ordered_at, :total_ariary, :supprime_le)'
);
$fixtures = [
    [
        'reference' => 'DASH-PENDING-TODAY',
        'owner_id' => (int) $userA['id'],
        'date' => $today,
        'status' => 'en_attente',
        'total' => 12500,
        'deleted' => null,
        'delete_customer' => false,
    ],
    [
        'reference' => 'DASH-ANNULLED-TODAY',
        'owner_id' => (int) $userA['id'],
        'date' => $today,
        'status' => 'annulee',
        'total' => 8000,
        'deleted' => null,
        'delete_customer' => false,
    ],
    [
        'reference' => 'DASH-OLD-30-DAYS',
        'owner_id' => (int) $userA['id'],
        'date' => $today->modify('-20 days'),
        'status' => 'confirmee',
        'total' => 5000,
        'deleted' => null,
        'delete_customer' => false,
    ],
    [
        'reference' => 'DASH-SOFT-DELETED',
        'owner_id' => (int) $userA['id'],
        'date' => $today,
        'status' => 'confirmee',
        'total' => 99000,
        'deleted' => $today->format('Y-m-d') . 'T12:00:00Z',
        'delete_customer' => false,
    ],
    [
        'reference' => 'DASH-DELETED-CUSTOMER',
        'owner_id' => (int) $userA['id'],
        'date' => $today,
        'status' => 'confirmee',
        'total' => 77000,
        'deleted' => null,
        'delete_customer' => true,
        'customer_id' => $deletedCustomerId,
    ],
    [
        'reference' => 'DASH-OTHER-OWNER',
        'owner_id' => (int) $userB['id'],
        'date' => $today,
        'status' => 'confirmee',
        'total' => 35000,
        'deleted' => null,
        'delete_customer' => false,
    ],
];

foreach ($fixtures as $fixture) {
    $date = $fixture['date']->format('Y-m-d');
    $insertOrder->execute([
        ':reference' => $fixture['reference'],
        ':customer_id' => $fixture['customer_id'] ?? $customers[$fixture['owner_id']],
        ':status' => $fixture['status'],
        ':pickup_date' => $today->modify('+5 days')->format('Y-m-d'),
        ':return_date' => $today->modify('+7 days')->format('Y-m-d'),
        ':pickup_location' => 'Agence A',
        ':return_location' => 'Agence A',
        ':ordered_at' => $date . 'T12:00:00Z',
        ':total_ariary' => $fixture['total'],
        ':supprime_le' => $fixture['deleted'],
    ]);
    if ($fixture['delete_customer']) {
        $pdo->prepare('UPDATE customer SET supprime_le = :deleted WHERE id = :id')->execute([
            ':deleted' => $today->format('Y-m-d') . 'T12:00:00Z',
            ':id' => $fixture['customer_id'],
        ]);
    }
}

$service = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));
$dashboard = $service->dashboard($userA, '7_days');
$dashboardPeriod = $dashboard['period'];
$dateFilters = ['from' => $dashboardPeriod['from'], 'to' => $dashboardPeriod['to']];

$revenueList = $service->list('orders', $dateFilters + ['exclude_cancelled' => '1'], $userA);
$listedRevenue = array_sum(array_map(
    static fn (array $order): int => (int) $order['total_ariary'],
    $revenueList
));
if ($listedRevenue !== (int) $dashboard['summary']['revenue_ariary']) {
    throw new RuntimeException('Le chiffre d’affaires du tableau de bord diffère de la liste filtrée.');
}

$pendingList = $service->list('orders', $dateFilters + ['status' => 'en_attente'], $userA);
if (count($pendingList) !== (int) $dashboard['summary']['pending_count']) {
    throw new RuntimeException('Le total en attente diffère de la liste filtrée.');
}

$todayString = $today->format('Y-m-d');
$todayList = $service->list('orders', ['from' => $todayString, 'to' => $todayString], $userA);
if (count($todayList) !== (int) $dashboard['summary']['today_count']) {
    throw new RuntimeException('Le total du jour diffère de la liste filtrée.');
}

$dashboard30Days = $service->dashboard($userA, '30_days');
if (
    (int) $dashboard30Days['summary']['revenue_ariary'] !== $listedRevenue + 5000
    || count($service->list('orders', [
        'from' => $dashboard30Days['period']['from'],
        'to' => $dashboard30Days['period']['to'],
        'exclude_cancelled' => '1',
    ], $userA)) === 0
) {
    throw new RuntimeException('La période de 30 jours n’inclut pas les réservations attendues.');
}

$dashboardMonth = $service->dashboard($userA, 'current_month');
if ($dashboardMonth['period']['from'] !== $today->modify('first day of this month')->format('Y-m-d')) {
    throw new RuntimeException('La période du mois en cours est incorrecte.');
}

try {
    $service->dashboard($userA, 'all');
    throw new RuntimeException('Une période hors liste blanche a été acceptée.');
} catch (InvalidArgumentException) {
}

echo "Totaux du tableau de bord égaux aux listes filtrées; suppressions logiques, annulations, propriétaires et périodes vérifiés.\n";
