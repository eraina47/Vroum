<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;

/* Historique des statuts : transitions autorisées, refus sans écriture, droits du client. */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/database/cli_bootstrap.php';
require __DIR__ . '/support/route_harness.php';

$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_status_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();

$users = new UserRepository($pdo);
$password = 'mot-de-passe-test-12';
foreach (['manager@test.example' => 'gestionnaire', 'client@test.example' => 'utilisateur'] as $email => $role) {
    $users->create(ucfirst($role) . ' Test', $email, password_hash($password, PASSWORD_DEFAULT));
    $users->updateRole((int) $users->findByEmail($email)['id'], $role);
}
$managerUser = $users->findByEmail('manager@test.example');
$clientUser = $users->findByEmail('client@test.example');

$service = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));
$categoryId = (int) $pdo->query("SELECT id FROM category WHERE name = 'Citadine'")->fetchColumn();
$day = static fn (int $offset): string => (new DateTimeImmutable('today', new DateTimeZone('UTC')))
    ->modify('+' . $offset . ' days')->format('Y-m-d');
$newOrder = static function (int $number) use ($service, $managerUser, $clientUser, $categoryId, $day): int {
    $car = $service->create('products', [
        'category_id' => (string) $categoryId, 'brand' => 'Toyota', 'model' => 'Yaris ' . $number,
        'year' => '2023', 'seats' => '5', 'transmission' => 'manuelle', 'fuel' => 'essence', 'doors' => '5',
        'luggage' => '2', 'air_conditioning' => '1', 'price_per_day' => '5000', 'deposit_amount' => '30000',
        'status' => 'disponible', 'plate_number' => 'ST-' . $number, 'description' => '',
    ], $managerUser);

    return $service->create('orders', [
        'pickup_date' => $day(10), 'return_date' => $day(12), 'pickup_location' => 'Agence',
        'return_location' => 'Agence', 'product_id' => [(string) $car],
    ], $clientUser);
};
$order = $newOrder(1);
$cancellable = $newOrder(2);
$confirmed = $newOrder(3);

$status = static fn (int $id): string => (string) $pdo->query('SELECT status FROM "order" WHERE id = ' . $id)->fetchColumn();
$history = static fn (int $id): array => $pdo
    ->query('SELECT old_status, new_status, changed_by_user_id FROM order_status_history WHERE order_id = '
        . $id . ' ORDER BY id')->fetchAll();

[$server, $baseUrl] = start_test_server($root, $databaseFile);
$exitCode = 0;
try {
    $manager = new Browser($baseUrl);
    $manager->login('manager@test.example', $password);
    $token = $manager->csrf('/clients/new');
    $client = new Browser($baseUrl);
    $client->login('client@test.example', $password);
    $clientToken = $client->csrf('/commandes/nouveau');
    $edit = static fn (string $newStatus, string $csrf): array => [
        '_csrf' => $csrf, 'status' => $newStatus, 'pickup_date' => $day(10), 'return_date' => $day(12),
        'pickup_location' => 'Agence', 'return_location' => 'Agence',
    ];

    echo "Transition valide\n";
    $manager->request('POST', '/commandes/' . $order . '/decision', ['_csrf' => $token, 'decision' => 'confirm']);
    $rows = $history($order);
    check($status($order) === 'confirmee' && count($rows) === 1, 'confirmer écrit une ligne d’historique');
    check(
        $rows[0]['old_status'] === 'en_attente' && $rows[0]['new_status'] === 'confirmee'
            && (int) $rows[0]['changed_by_user_id'] === (int) $managerUser['id'],
        'la ligne contient l’ancien statut, le nouveau et l’auteur'
    );
    $page = $manager->request('GET', '/commandes/' . $order)['body'];
    check(str_contains($page, 'Historique des statuts') && str_contains($page, 'Gestionnaire Test'), 'la fiche affiche l’historique');

    echo "Transitions interdites\n";
    $form = $manager->request('GET', '/commandes/' . $order . '/edit')['body'];
    check(
        str_contains($form, 'value="en_cours"') && str_contains($form, 'value="annulee"')
            && !str_contains($form, 'value="terminee"') && !str_contains($form, 'value="en_attente"'),
        'le formulaire ne propose que les statuts atteignables'
    );
    $data = $edit('terminee', $token);
    $data['pickup_location'] = 'Ne doit pas être écrit';
    $response = $manager->request('POST', '/commandes/' . $order, $data);
    check($response['status'] === 422 && $status($order) === 'confirmee', 'confirmee -> terminee est refusé (422)');
    check(count($history($order)) === 1, 'aucune ligne d’historique n’est ajoutée');
    check(
        $pdo->query('SELECT pickup_location FROM "order" WHERE id = ' . $order)->fetchColumn() === 'Agence',
        'les autres champs ne sont pas écrits non plus'
    );
    $manager->request('POST', '/commandes/' . $order . '/terminer', ['_csrf' => $token]);
    check($status($order) === 'confirmee' && count($history($order)) === 1, '« Terminer » est refusé avant « en cours »');

    echo "Client\n";
    $response = $client->request('POST', '/commandes/' . $cancellable, $edit('confirmee', $clientToken));
    check($response['status'] === 403 && $status($cancellable) === 'en_attente', 'le client ne peut pas confirmer (403)');
    foreach (['decision', 'terminer'] as $action) {
        $response = $client->request('POST', '/commandes/' . $cancellable . '/' . $action, ['_csrf' => $clientToken, 'decision' => 'confirm']);
        check($response['status'] === 403, 'le client reçoit 403 sur /' . $action);
    }
    check($history($cancellable) === [], 'les refus n’écrivent rien');
    $manager->request('POST', '/commandes/' . $confirmed . '/decision', ['_csrf' => $token, 'decision' => 'confirm']);
    $response = $client->request('POST', '/commandes/' . $confirmed . '/annuler', ['_csrf' => $clientToken]);
    check($response['status'] === 403 && $status($confirmed) === 'confirmee', 'le client ne peut pas annuler une réservation confirmée');
    $response = $client->request('POST', '/commandes/' . $cancellable . '/annuler', ['_csrf' => $clientToken]);
    check($response['status'] === 303 && $status($cancellable) === 'annulee', 'le client annule sa réservation en attente');
    check(count($history($cancellable)) === 1, 'cette annulation est historisée');

    echo "Cycle complet et états finaux\n";
    $manager->request('POST', '/commandes/' . $order, $edit('en_cours', $token));
    $manager->request('POST', '/commandes/' . $order . '/terminer', ['_csrf' => $token]);
    check($status($order) === 'terminee' && count($history($order)) === 3, 'confirmee -> en_cours -> terminee');
    foreach (['en_attente', 'confirmee', 'en_cours', 'annulee'] as $target) {
        check($manager->request('POST', '/commandes/' . $order, $edit($target, $token))['status'] === 422, 'terminee -> ' . $target . ' refusé');
    }
    check(count($history($order)) === 3, 'un état final n’écrit plus rien');

    echo "\nTous les tests d’historique des statuts ont réussi.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, "\n" . $exception->getMessage() . "\n");
    $exitCode = 1;
} finally {
    proc_terminate($server);
    proc_close($server);
    unset($pdo, $users, $service);
    @unlink($databaseFile);
}
exit($exitCode);
