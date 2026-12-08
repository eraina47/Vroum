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

    public function search(): void
    {
        $this->renderCatalog('Rechercher une voiture', true, true);
    }

    private function renderCatalog(string $title, bool $includeUnavailable, bool $showSearchForm = false): void
    {
        $currentUser = $_SESSION['current_user'] ?? null;
        $errors = [];
        $filters = [
            'q' => $this->queryString('q', 120, $errors),
            'pickup_location' => $showSearchForm ? '' : $this->queryString('pickup_location', 250, $errors),
            'pickup_date' => $showSearchForm ? '' : $this->queryString('pickup_date', 10, $errors),
            'return_date' => $showSearchForm ? '' : $this->queryString('return_date', 10, $errors),
            'category' => $showSearchForm ? '' : $this->queryString('category', 12, $errors),
            'transmission' => $showSearchForm ? '' : $this->queryString('transmission', 20, $errors),
            'fuel' => $showSearchForm ? '' : $this->queryString('fuel', 20, $errors),
            'seats' => $showSearchForm ? '' : $this->queryString('seats', 3, $errors),
            'max_budget' => $showSearchForm ? '' : $this->queryString('max_budget', 12, $errors),
            'sort' => $showSearchForm ? 'name' : $this->queryString('sort', 20, $errors, 'name'),
        ];
        $pageValue = $this->queryString('page', 8, $errors, '1');
        $page = filter_var($pageValue, FILTER_VALIDATE_INT);
        if ($page === false || $page < 1 || $page > 100000) {
            $errors[] = 'Le numéro de page est invalide.';
            $page = 1;
        }

        $filters['available_only'] = false;
        if (!$showSearchForm && isset($_GET['available_only'])) {
            $availableOnly = $this->queryString('available_only', 1, $errors);
            if ($availableOnly !== '1') {
                $errors[] = 'Le filtre de disponibilité est invalide.';
            } else {
                $filters['available_only'] = true;
            }
        }

        if ($filters['q'] !== '' && mb_strlen($filters['q'], 'UTF-8') > 120) {
            $errors[] = 'La recherche ne peut pas dépasser 120 caractères.';
        }

        if ($filters['category'] !== '') {
            $categoryId = filter_var($filters['category'], FILTER_VALIDATE_INT);
            if ($categoryId === false || $categoryId < 1) {
                $errors[] = 'La catégorie sélectionnée est invalide.';
            } else {
                $filters['category'] = $categoryId;
            }
        }

        if ($filters['transmission'] !== ''
            && !in_array($filters['transmission'], ['manuelle', 'automatique'], true)
        ) {
            $errors[] = 'La boîte de vitesses sélectionnée est invalide.';
        }
        if ($filters['fuel'] !== ''
            && !in_array($filters['fuel'], ['essence', 'diesel', 'hybride', 'électrique'], true)
        ) {
            $errors[] = 'Le carburant sélectionné est invalide.';
        }
        if ($filters['seats'] !== '') {
            $seats = filter_var($filters['seats'], FILTER_VALIDATE_INT);
            if ($seats === false || $seats < 1 || $seats > 100) {
                $errors[] = 'Le nombre minimum de places est invalide.';
            } else {
                $filters['seats'] = $seats;
            }
        }

        $sorts = ['price_asc', 'price_desc', 'newest', 'name'];
        if (!in_array($filters['sort'], $sorts, true)) {
            $errors[] = 'Le tri sélectionné est invalide.';
            $filters['sort'] = 'newest';
        }

        $filters['max_budget_cents'] = '';
        if ($filters['max_budget'] !== '') {
            if (preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?\z/', $filters['max_budget'], $matches) !== 1) {
                $errors[] = 'Le budget maximum doit être un montant positif ou nul avec au plus deux décimales.';
            } else {
                [$euros, $cents] = array_pad(explode('.', $filters['max_budget'], 2), 2, '');
                $filters['max_budget_cents'] = (int) $euros * 100 + (int) str_pad($cents, 2, '0');
            }
        }

        $hasPickupDate = $filters['pickup_date'] !== '';
        $hasReturnDate = $filters['return_date'] !== '';
        $rentalDays = 0;
        if ($hasPickupDate !== $hasReturnDate) {
            $errors[] = 'Renseignez les deux dates pour vérifier la disponibilité.';
        } elseif ($hasPickupDate) {
            $pickupDate = $this->parseDate($filters['pickup_date']);
            $returnDate = $this->parseDate($filters['return_date']);
            if ($pickupDate === null || $returnDate === null || $returnDate <= $pickupDate) {
                $errors[] = 'La date de retour doit être valide et postérieure à la date de départ.';
            } else {
                $rentalDays = (int) $pickupDate->diff($returnDate)->format('%a');
            }
        }
        $filters['rental_days'] = $rentalDays;

        $results = ['products' => [], 'total' => 0, 'page' => $page, 'pages' => 1];
        if ($errors === [] && (!$showSearchForm || $filters['q'] !== '')) {
            $results = $this->records->searchCatalog($filters, $page, $includeUnavailable);
        }

        foreach ($results['products'] as &$product) {
            $product['is_available'] = (bool) $product['is_available_period'];
            $product['availability_detail'] = match ($product['status']) {
                'maintenance' => 'En maintenance',
                'hors_service' => 'Hors service',
                default => $product['is_available']
                    ? null
                    : ($rentalDays > 0
                        ? 'Indisponible sur cette période'
                        : $this->formatRentalReturn(
                            $this->availability->getNextAvailableDate((int) $product['id'])
                        )),
            };
            $product['estimated_total_cents'] = $rentalDays > 0
                ? (int) $product['price_per_day'] * $rentalDays
                : null;
        }
        unset($product);

        $queryParams = [];
        foreach ([
            'q', 'pickup_location', 'pickup_date', 'return_date', 'category',
            'transmission', 'fuel', 'seats', 'max_budget',
        ] as $key) {
            if ($filters[$key] !== '' && is_scalar($filters[$key])) {
                $queryParams[$key] = $filters[$key];
            }
        }
        if ($filters['available_only']) {
            $queryParams['available_only'] = '1';
        }
        $queryParams['sort'] = $filters['sort'];
        if ($results['page'] > 1) {
            $queryParams['page'] = $results['page'];
        }
        $queryString = http_build_query($queryParams);
        $searchFormUrl = '/accueil/recherche';
        $catalogReturnUrl = '/accueil' . ($queryString === '' ? '' : '?' . $queryString);

        View::render($showSearchForm ? 'records/catalog_search' : 'records/catalog', [
            'title' => $title,
            'products' => $results['products'],
            'totalResults' => $results['total'],
            'page' => $results['page'],
            'pages' => $results['pages'],
            'filters' => $filters,
            'queryParams' => $queryParams,
            'queryString' => $queryString,
            'searchFormUrl' => $searchFormUrl,
            'catalogReturnUrl' => $catalogReturnUrl,
            'searchErrors' => $errors,
            'categories' => $this->records->formOptions('products', $currentUser)['categories'],
            'pickupDateSelected' => $hasPickupDate && $hasReturnDate && $rentalDays > 0,
            'rentalDays' => $rentalDays,
            'isHome' => $includeUnavailable,
            'canReserve' => Permissions::allows(
                is_array($currentUser) ? ($currentUser['role'] ?? null) : null,
                'orders.create'
            ),
        ]);
    }

<<<<<<< HEAD
    private function queryString(string $key, int $maxLength, array &$errors, string $default = ''): string
    {
        if (!array_key_exists($key, $_GET)) {
            return $default;
        }
        if (!is_string($_GET[$key]) || mb_strlen($_GET[$key], 'UTF-8') > $maxLength) {
            $errors[] = 'Un des paramètres de recherche est invalide.';
            return $default;
        }

        return trim($_GET[$key]);
    }

    private function parseDate(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
=======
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
>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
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
