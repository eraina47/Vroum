<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$databaseFile = $argv[1] ?? 'database' . DIRECTORY_SEPARATOR . 'vroum_large.sqlite';
if (!str_starts_with($databaseFile, DIRECTORY_SEPARATOR) && !preg_match('/^[A-Za-z]:[\\\\\/]/', $databaseFile)) {
    $databaseFile = $root . DIRECTORY_SEPARATOR . $databaseFile;
}
$databaseDirectory = realpath(dirname($databaseFile));
if ($databaseDirectory === false) {
    throw new RuntimeException('Le dossier de la base demandée n’existe pas.');
}
$databaseFile = $databaseDirectory . DIRECTORY_SEPARATOR . basename($databaseFile);
if (file_exists($databaseFile)) {
    throw new RuntimeException(
        'La base de benchmark existe déjà; choisissez un autre chemin pour éviter d’écraser des données.'
    );
}

putenv('VROUM_DB_PATH=' . $databaseFile);
require __DIR__ . DIRECTORY_SEPARATOR . 'cli_bootstrap.php';

$pdo = connect_database();
$pdo->beginTransaction();
try {
    $customer = $pdo->prepare(
        'INSERT INTO customer (name, email, phone, address)
         VALUES (:name, :email, :phone, :address)'
    );
    $customer->execute([
        ':name' => 'Client Benchmark',
        ':email' => 'benchmark@example.test',
        ':phone' => '',
        ':address' => 'Données générées pour mesure',
    ]);
    $customerId = (int) $pdo->lastInsertId();

    $insert = $pdo->prepare(
        'INSERT INTO "order" (
            reference, customer_id, status, pickup_date, return_date,
            pickup_location, return_location, ordered_at, total_ariary
        ) VALUES (
            :reference, :customer_id, :status, :pickup_date, :return_date,
            :pickup_location, :return_location, :ordered_at, :total_ariary
        )'
    );
    $statuses = ['en_attente', 'confirmee', 'en_cours', 'terminee', 'annulee'];
    $startTimestamp = gmmktime(0, 0, 0, 1, 1, 2025);
    $yearSeconds = 365 * 24 * 60 * 60;
    $seedStartedAt = microtime(true);
    for ($index = 0; $index < 100000; $index++) {
        $timestamp = $startTimestamp + (int) floor($index * $yearSeconds / 100000);
        $pickupTimestamp = $timestamp + 86400;
        $insert->execute([
            ':reference' => 'BENCH-' . str_pad((string) ($index + 1), 6, '0', STR_PAD_LEFT),
            ':customer_id' => $customerId,
            ':status' => $statuses[$index % count($statuses)],
            ':pickup_date' => gmdate('Y-m-d', $pickupTimestamp),
            ':return_date' => gmdate('Y-m-d', $pickupTimestamp + 2 * 86400),
            ':pickup_location' => 'Agence Benchmark',
            ':return_location' => 'Agence Benchmark',
            ':ordered_at' => gmdate('Y-m-d\TH:i:s\Z', $timestamp),
            ':total_ariary' => 10000 + ($index % 50000),
        ]);
    }
    $pdo->commit();
    $seedDuration = microtime(true) - $seedStartedAt;
    $pdo->exec('ANALYZE "order"');
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

$dateParameters = [
    ':from' => '2025-06-01T00:00:00Z',
    ':to' => '2025-07-01T00:00:00Z',
];
$queries = [
    'Liste paginée (plage de dates)' => [
        'SELECT o.id, o.reference, c.name AS customer_name, o.status, o.ordered_at, o.total_ariary
         FROM "order" o
         JOIN customer c ON c.id = o.customer_id
         WHERE o.supprime_le IS NULL
           AND c.supprime_le IS NULL
           AND o.ordered_at >= :from
           AND o.ordered_at < :to
         ORDER BY o.ordered_at DESC, o.id DESC
         LIMIT 25 OFFSET 0',
        $dateParameters,
    ],
    'Décompte (plage de dates)' => [
        'SELECT COUNT(*)
         FROM "order" o
         JOIN customer c ON c.id = o.customer_id
         WHERE o.supprime_le IS NULL
           AND c.supprime_le IS NULL
           AND o.ordered_at >= :from
           AND o.ordered_at < :to',
        $dateParameters,
    ],
    'Réservations confirmées (plage de dates)' => [
        'SELECT o.id, o.reference, c.name AS customer_name, o.status, o.ordered_at, o.total_ariary
         FROM "order" o
         JOIN customer c ON c.id = o.customer_id
         WHERE o.supprime_le IS NULL
           AND c.supprime_le IS NULL
           AND o.status = :status
           AND o.ordered_at >= :from
           AND o.ordered_at < :to
         ORDER BY o.ordered_at DESC, o.id DESC
         LIMIT 25 OFFSET 0',
        $dateParameters + [':status' => 'confirmee'],
    ],
];

$measure = static function (PDO $pdo, string $sql, array $parameters): float {
    $statement = $pdo->prepare($sql);
    $durations = [];
    for ($run = 0; $run < 11; $run++) {
        $startedAt = microtime(true);
        $statement->execute($parameters);
        $statement->fetchAll(PDO::FETCH_NUM);
        $durations[] = (microtime(true) - $startedAt) * 1000;
        $statement->closeCursor();
    }
    sort($durations);

    return $durations[5];
};

echo 'Base isolée : ' . $databaseFile . PHP_EOL;
echo 'Réservations générées : 100000 en ' . number_format($seedDuration, 3, ',', ' ') . ' s' . PHP_EOL;
echo PHP_EOL . 'Temps médian des requêtes (11 exécutions, ms)' . PHP_EOL;
foreach ($queries as $label => [$sql, $parameters]) {
    printf("  %-48s %8.3f ms\n", $label, $measure($pdo, $sql, $parameters));
}

echo PHP_EOL . 'EXPLAIN QUERY PLAN' . PHP_EOL;
foreach ($queries as $label => [$sql, $parameters]) {
    echo $label . ':' . PHP_EOL;
    $explain = $pdo->prepare('EXPLAIN QUERY PLAN ' . $sql);
    $explain->execute($parameters);
    foreach ($explain->fetchAll() as $planRow) {
        echo '  ' . $planRow['detail'] . PHP_EOL;
    }
}
