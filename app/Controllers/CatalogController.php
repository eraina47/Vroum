<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;
use Vroum\Support\Permissions;
use Vroum\Support\View;

final class CatalogController
{
    public function __construct(
        private readonly RecordService $records,
        private readonly AvailabilityService $availability
    ) {
    }

    public function index(): void
    {
        $currentUser = $_SESSION['current_user'] ?? null;
        if (is_array($currentUser) && ($currentUser['role'] ?? null) !== 'visiteur') {
            header('Location: /accueil', true, 303);
            return;
        }

        $this->renderCatalog('Catalogue des voitures', false);
    }

    public function home(): void
    {
        $this->renderHomeCatalog();
    }

    private function renderCatalog(string $title, bool $includeUnavailable): void
    {
        $currentUser = $_SESSION['current_user'] ?? null;
        $products = $this->records->list(
            'products',
            ['sort' => $_GET['sort'] ?? 'name', 'direction' => $_GET['direction'] ?? 'asc'],
            $currentUser
        );
        if (!$includeUnavailable) {
            $products = array_values(array_filter(
                $products,
                static fn (array $product): bool => $product['status'] === 'disponible'
            ));
        }
        foreach ($products as &$product) {
            $productId = (int) $product['id'];
            $product['is_available_today'] = $this->availability->isAvailableToday($productId);
            $product['availability_detail'] = match ($product['status']) {
                'maintenance' => 'En maintenance',
                'hors_service' => 'Hors service',
                default => $product['is_available_today']
                    ? null
                    : $this->formatRentalReturn($this->availability->getNextAvailableDate($productId)),
            };
        }
        unset($product);

        View::render('records/catalog', [
            'title' => $title,
            'products' => $products,
            'canReserve' => Permissions::allows(
                is_array($currentUser) ? ($currentUser['role'] ?? null) : null,
                'orders.create'
            ),
        ]);
    }

    private function renderHomeCatalog(): void
    {
        $currentUser = $_SESSION['current_user'] ?? null;
        $categories = $this->records->formOptions('products', $currentUser)['categories'];
        $errors = [];
        $values = [];
        foreach ([
            'q',
            'pickup_location',
            'pickup_date',
            'return_date',
            'category',
            'transmission',
            'fuel',
            'seats',
            'budget_max',
            'available_only',
            'sort',
            'page',
        ] as $key) {
            $rawValue = $_GET[$key] ?? '';
            if (!is_string($rawValue) && !is_int($rawValue)) {
                $errors[] = 'Un des paramètres de recherche est invalide.';
                $values[$key] = '';
                continue;
            }
            $values[$key] = (string) $rawValue;
        }

        $query = trim($values['q']);
        if (strlen($query) > 120) {
            $errors[] = 'La recherche ne peut pas dépasser 120 caractères.';
            $query = '';
        }
        $pickupLocation = trim($values['pickup_location']);
        if (strlen($pickupLocation) > 250) {
            $errors[] = 'Le lieu de retrait ne peut pas dépasser 250 caractères.';
            $pickupLocation = '';
        }

        $pickupDate = $values['pickup_date'];
        $returnDate = $values['return_date'];
        $hasRentalPeriod = $pickupDate !== '' || $returnDate !== '';
        $validRentalPeriod = false;
        if ($hasRentalPeriod) {
            if (!$this->isIsoDate($pickupDate) || !$this->isIsoDate($returnDate) || $pickupDate >= $returnDate) {
                $errors[] = 'Saisissez des dates de départ et de retour valides (le retour doit être après le départ).';
            } else {
                $validRentalPeriod = true;
            }
        }

        $filters = [
            'q' => $query,
            'sort' => in_array($values['sort'], ['price_asc', 'price_desc', 'recent', 'name'], true)
                ? $values['sort']
                : 'name',
        ];
        if ($values['sort'] !== '' && !in_array($values['sort'], ['price_asc', 'price_desc', 'recent', 'name'], true)) {
            $errors[] = 'Le tri sélectionné est invalide.';
        }
        if ($values['category'] !== '') {
            $categoryId = filter_var($values['category'], FILTER_VALIDATE_INT);
            $categoryIds = array_map(static fn (array $category): int => (int) $category['id'], $categories);
            if ($categoryId === false || !in_array((int) $categoryId, $categoryIds, true)) {
                $errors[] = 'La catégorie sélectionnée est invalide.';
            } else {
                $filters['category'] = (int) $categoryId;
            }
        }
        if ($values['transmission'] !== '') {
            if (in_array($values['transmission'], ['manuelle', 'automatique'], true)) {
                $filters['transmission'] = $values['transmission'];
            } else {
                $errors[] = 'La boîte sélectionnée est invalide.';
            }
        }
        if ($values['fuel'] !== '') {
            if (in_array($values['fuel'], ['essence', 'diesel', 'hybride', 'électrique'], true)) {
                $filters['fuel'] = $values['fuel'];
            } else {
                $errors[] = 'Le carburant sélectionné est invalide.';
            }
        }
        if ($values['seats'] !== '') {
            $seats = filter_var($values['seats'], FILTER_VALIDATE_INT);
            if ($seats === false || $seats < 1 || $seats > 100) {
                $errors[] = 'Le nombre de places doit être compris entre 1 et 100.';
            } else {
                $filters['seats'] = $seats;
            }
        }
        if ($values['budget_max'] !== '') {
            if (preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?\z/', $values['budget_max'], $matches) !== 1) {
                $errors[] = 'Saisissez un budget maximum valide.';
            } else {
                [$whole, $fraction] = array_pad(explode('.', $values['budget_max'], 2), 2, '');
                $filters['budget_cents'] = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
            }
        }
        if ($values['available_only'] !== '') {
            if (in_array($values['available_only'], ['1', 'on'], true)) {
                $filters['available_only'] = true;
            } else {
                $errors[] = 'Le filtre de disponibilité est invalide.';
            }
        }

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $availabilityStart = $validRentalPeriod ? $pickupDate : $today->format('Y-m-d');
        $availabilityEnd = $validRentalPeriod
            ? $returnDate
            : $today->modify('+1 day')->format('Y-m-d');
        $filters['availability_start'] = $availabilityStart;
        $filters['availability_end'] = $availabilityEnd;
        $rentalDays = $validRentalPeriod
            ? (int) (new DateTimeImmutable($pickupDate, new DateTimeZone('UTC')))
                ->diff(new DateTimeImmutable($returnDate, new DateTimeZone('UTC')))
                ->days
            : null;
        $filters['budget_days'] = $rentalDays ?? 1;
        $page = filter_var($values['page'], FILTER_VALIDATE_INT);
        if ($page === false || $page < 1) {
            if ($values['page'] !== '') {
                $errors[] = 'Le numéro de page est invalide.';
            }
            $page = 1;
        }

        $catalog = $this->records->catalogPage($filters, (int) $page, 12);
        foreach ($catalog['products'] as &$product) {
            $product['is_available'] = (bool) $product['is_available'];
            $product['rental_days'] = $rentalDays;
            $product['estimated_total_cents'] = $rentalDays === null
                ? null
                : (int) $product['price_per_day'] * $rentalDays;
            $product['availability_detail'] = match ($product['status']) {
                'maintenance' => 'En maintenance',
                'hors_service' => 'Hors service',
                default => $product['is_available'] || $validRentalPeriod
                    ? null
                    : $this->formatRentalReturn(
                        $this->availability->getNextAvailableDate((int) $product['id'])
                    ),
            };
        }
        unset($product);

        $queryParameters = [];
        foreach ([
            'q',
            'pickup_location',
            'pickup_date',
            'return_date',
            'category',
            'transmission',
            'fuel',
            'seats',
            'budget_max',
            'available_only',
            'sort',
            'page',
        ] as $key) {
            if (isset($_GET[$key]) && (is_string($_GET[$key]) || is_int($_GET[$key])) && $_GET[$key] !== '') {
                $queryParameters[$key] = (string) $_GET[$key];
            }
        }
        $returnUrl = '/accueil' . ($queryParameters === [] ? '' : '?' . http_build_query($queryParameters));

        View::render('records/catalog', [
            'title' => 'Toutes les voitures',
            'products' => $catalog['products'],
            'canReserve' => Permissions::allows(
                is_array($currentUser) ? ($currentUser['role'] ?? null) : null,
                'orders.create'
            ),
            'catalogSearch' => true,
            'categories' => $categories,
            'formValues' => $values,
            'errors' => array_values(array_unique($errors)),
            'rentalDays' => $rentalDays,
            'page' => $catalog['page'],
            'pages' => $catalog['pages'],
            'totalProducts' => $catalog['total'],
            'pageQuery' => $queryParameters,
            'returnUrl' => $returnUrl,
            'pickupLocation' => $pickupLocation,
        ]);
    }

    private function isIsoDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function formatRentalReturn(?string $date): string
    {
        if ($date === null) {
            return 'Indisponible';
        }

        $returnDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        if ($returnDate === false) {
            throw new \RuntimeException('La date de retour enregistrée est invalide.');
        }

        return 'Louée jusqu’au ' . $returnDate->format('d/m/Y');
    }
}
