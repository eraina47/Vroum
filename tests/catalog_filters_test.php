<?php

declare(strict_types=1);

use Vroum\Controllers\CatalogController;
use Vroum\Repositories\RecordRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;

require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
$pdo->exec("INSERT OR IGNORE INTO category (id, name) VALUES (1, 'Citadine'), (2, 'SUV')");

$insert = $pdo->prepare(
    'INSERT INTO product (category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
         air_conditioning, price_per_day, deposit_amount, status, plate_number)
     VALUES (?, \'Test\', ?, 2025, ?, ?, ?, 5, 2, 1, ?, 0, ?, ?)'
);
foreach ([
    [1, 'Alpha', 5, 'manuelle', 'essence', 100000, 'disponible'],
    [1, 'Bravo', 5, 'automatique', 'hybride', 150000, 'disponible'],
    [2, 'Charlie', 7, 'automatique', 'hybride', 250000, 'disponible'],
    [2, 'Delta', 7, 'automatique', 'hybride', 200000, 'maintenance'],
] as $index => $car) {
    $insert->execute([...$car, 'F-' . $index]);
}

$controller = new CatalogController(
    new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo)),
    new AvailabilityService($pdo)
);
$_SESSION = ['current_user' => ['id' => 1, 'display_name' => 'Client', 'role' => 'utilisateur']];

$render = static function (array $query) use ($controller): string {
    $_GET = $query;
    ob_start();
    $controller->home();

    return (string) ob_get_clean();
};
$names = static function (string $html): array {
    preg_match_all('/alt="Test (\w+)"/', $html, $matches);

    return $matches[1];
};
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('ÉCHEC : ' . $message);
    }
};

$check($names($render(['sort' => 'price_asc'])) === ['Alpha', 'Bravo', 'Delta', 'Charlie'], 'tri croissant');
$check($names($render(['sort' => 'price_desc'])) === ['Charlie', 'Delta', 'Bravo', 'Alpha'], 'tri décroissant');

$combined = [
    'category' => '2', 'transmission' => 'automatique', 'fuel' => 'hybride', 'seats' => '6',
    'max_budget' => '250000', 'sort' => 'price_asc',
];
$check($names($render($combined)) === ['Delta', 'Charlie'], 'catégorie + boîte + carburant + places + budget');
$page = $render($combined + ['available_only' => '1']);
$check($names($page) === ['Charlie'], 'filtres combinés + disponibles seulement');
foreach (['<option value="2" selected', 'value="automatique" selected', 'value="hybride" selected',
    'value="price_asc" selected', 'value="6"', 'value="250000"', 'value="1" checked'] as $kept) {
    $check(str_contains($page, $kept), 'valeur conservée : ' . $kept);
}

$day = static fn (int $offset): string => (new DateTimeImmutable('today', new DateTimeZone('UTC')))
    ->modify("+$offset days")->format('Y-m-d');
$dates = ['pickup_date' => $day(5), 'return_date' => $day(7), 'max_budget' => '300000'];
$page = $render($dates + ['pickup_location' => 'Aéroport']);
$check($names($page) === ['Alpha', 'Bravo'], 'avec dates, le budget porte sur le total du séjour');
$check(str_contains($page, 'value="' . $day(5) . '"') && str_contains($page, 'value="Aéroport"'), 'dates et lieu conservés');

$empty = $render(['fuel' => 'diesel', 'transmission' => 'manuelle']);
$check(
    str_contains($empty, 'Aucune voiture ne correspond') && str_contains($empty, 'href="/accueil">Réinitialiser'),
    'message sans résultat avec réinitialisation'
);

for ($i = 1; $i <= 12; $i++) {
    $insert->execute([1, sprintf('Extra%02d', $i), 5, 'manuelle', 'essence', 90000, 'disponible', 'X-' . $i]);
}
$filters = ['category' => '1', 'transmission' => 'manuelle', 'sort' => 'price_desc'];
$first = $render($filters);
$check(count($names($first)) === 12 && str_contains($first, 'category=1&amp;transmission=manuelle&amp;sort=price_desc&amp;page=2'), 'la pagination garde les filtres');
$check($names($render($filters + ['page' => '2'])) === ['Extra01'], 'page 2 côté serveur');

$script = (string) file_get_contents(dirname(__DIR__) . '/public/js/vroum.js');
$check(str_contains($script, 'setTimeout(search, 400)'), 'debounce de 400 ms');

echo "Filtres combinés, tri, pagination et formulaire validés.\n";
