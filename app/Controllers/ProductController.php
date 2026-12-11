<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use Vroum\Services\RecordService;
use Vroum\Support\Csrf;
use Vroum\Support\FlashMessage;
use Vroum\Support\HttpErrorResponder;
use Vroum\Support\Permissions;
use Vroum\Support\RecordListUrl;
use Vroum\Support\View;

final class ProductController
{
    public function __construct(private readonly RecordService $records)
    {
    }

    public function index(): void
    {
        $user = $_SESSION['current_user'] ?? null;
        $filters = $_GET;
        if (!is_array($user) || ($user['role'] ?? null) === 'visiteur') {
            $filters['status'] = 'disponible';
        }
        $page = $this->records->listPage('products', $filters, $user);

        View::render('records/list', [
            'title' => 'Véhicules',
            'entity' => 'products',
            'records' => $page['records'],
            'pagination' => $page,
            'listPath' => '/produits',
            'categories' => $this->records->formOptions('products', $user)['categories'],
        ]);
    }

    public function show(string $id): void
    {
        $productId = filter_var($id, FILTER_VALIDATE_INT);
        $record = $productId === false
            ? null
            : $this->records->find('products', (int) $productId, $_SESSION['current_user'] ?? null);
        $user = $_SESSION['current_user'] ?? null;
        if (
            $record === null
            || (
                (!is_array($user) || ($user['role'] ?? null) === 'visiteur')
                && $record['status'] !== 'disponible'
            )
        ) {
            HttpErrorResponder::notFound();
            return;
        }

        $backUrl = $this->catalogReturnUrl($_GET['return'] ?? null);
        if ($backUrl === '/produits') {
            $catalogSource = $_GET['_catalog'] ?? null;
            if (in_array($catalogSource, ['home', 'public'], true)) {
                $backUrl = $catalogSource === 'home' ? '/accueil' : '/catalogue';
                $returnParams = [];
                foreach ([
                    'q', 'pickup_location', 'pickup_date', 'return_date', 'category',
                    'transmission', 'fuel', 'seats', 'max_budget', 'available_only', 'sort', 'page',
                ] as $key) {
                    if (isset($_GET[$key]) && is_scalar($_GET[$key])) {
                        $returnParams[$key] = (string) $_GET[$key];
                    }
                }
                if ($returnParams !== []) {
                    $backUrl .= '?' . http_build_query($returnParams);
                }
            }
        }

        View::render('records/show', [
            'title' => 'Détail du véhicule',
            'entity' => 'products',
            'record' => $record,
            'backUrl' => $backUrl,
        ]);
    }

    public function vehicleDetail(string $id): void
    {
        $productId = filter_var($id, FILTER_VALIDATE_INT);
        if ($productId === false || $productId < 1) {
            HttpErrorResponder::notFound();
            return;
        }

        $vehicle = $this->records->vehicleDetail((int) $productId);
        if ($vehicle === null) {
            HttpErrorResponder::notFound();
            return;
        }

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $todayString = $today->format('Y-m-d');
        $periods = $this->records->vehicleReservations((int) $productId, $todayString);
        $isAvailable = $vehicle['status'] === 'disponible';
        $unavailableReason = match ($vehicle['status']) {
            'maintenance' => 'Ce véhicule est en maintenance.',
            'hors_service' => 'Ce véhicule est hors service.',
            default => null,
        };
        $bookingPeriods = [];
        foreach ($periods as $period) {
            $bookingPeriods[] = [
                'pickup_date' => $this->formatDate($period['pickup_date']),
                'return_date' => $this->formatDate($period['return_date']),
            ];
            if (
                in_array($period['status'], ['confirmee', 'en_cours'], true)
                || (
                    $period['pickup_date'] <= $todayString
                    && $period['return_date'] > $todayString
                )
            ) {
                $isAvailable = false;
                $unavailableReason = in_array($period['status'], ['confirmee', 'en_cours'], true)
                    ? 'Ce véhicule est déjà réservé. Un gestionnaire doit le remettre disponible.'
                    : 'Ce véhicule est déjà réservé pour la période en cours.';
            }
        }

        $currentUser = $_SESSION['current_user'] ?? null;
        $role = is_array($currentUser) ? ($currentUser['role'] ?? null) : null;
        $isAuthenticated = is_array($currentUser);
        $homeUrl = $isAuthenticated && $role !== 'visiteur' ? '/accueil' : '/catalogue';

        View::render('records/vehicle_detail', [
            'title' => $vehicle['brand'] . ' ' . $vehicle['model'],
            'vehicle' => $vehicle,
            'bookingPeriods' => $bookingPeriods,
            'similarVehicles' => $this->records->similarVehicles(
                (int) $vehicle['category_id'],
                (int) $vehicle['id']
            ),
            'rentalOptions' => $this->records->rentalOptions(),
            'isAvailable' => $isAvailable,
            'unavailableReason' => $unavailableReason,
            'canReserve' => Permissions::allows($role, 'orders.create'),
            'isAuthenticated' => $isAuthenticated,
            'canManageAvailability' => Permissions::canAccessAllRecords($role),
            'homeUrl' => $homeUrl,
            'categoryUrl' => $homeUrl . '?category=' . (int) $vehicle['category_id'],
            'reservationUrl' => '/commandes/nouveau?product_id=' . (int) $vehicle['id'],
        ]);
    }

    public function setAvailability(string $id): void
    {
        $user = $_SESSION['current_user'] ?? null;
        $role = is_array($user) ? ($user['role'] ?? null) : null;
        if (!Permissions::canAccessAllRecords($role)) {
            HttpErrorResponder::forbidden();
            return;
        }
        if (!Csrf::isValid($_POST['_csrf'] ?? null)) {
            \Flight::response()->status(400);
            View::render('errors/400', ['title' => 'Requête expirée']);
            return;
        }

        $productId = filter_var($id, FILTER_VALIDATE_INT);
        if ($productId === false || $productId < 1 || $this->records->vehicleDetail((int) $productId) === null) {
            HttpErrorResponder::notFound();
            return;
        }

        $decision = $_POST['availability'] ?? null;
        if (!in_array($decision, ['available', 'unavailable'], true)) {
            FlashMessage::set('error', 'Action invalide.');
        } else {
            $error = $this->records->setVehicleAvailability(
                (int) $productId,
                $decision === 'available',
                is_array($user) ? $user : null
            );
            if ($error !== null) {
                FlashMessage::set('error', $error);
            } else {
                FlashMessage::set(
                    'success',
                    $decision === 'available'
                        ? 'Le véhicule est maintenant disponible.'
                        : 'Le véhicule est maintenant indisponible.'
                );
            }
        }

        $returnToHome = ($_POST['return'] ?? null) === 'home';
        header(
            'Location: ' . ($returnToHome ? '/accueil' : '/voitures/' . (int) $productId),
            true,
            303
        );
        exit;
    }

    private function catalogReturnUrl(mixed $candidate): string
    {
        if (!is_string($candidate)) {
            return '/produits';
        }
        $parts = parse_url($candidate);
        if (is_array($parts) && ($parts['path'] ?? null) === '/produits') {
            return RecordListUrl::fromReturn('products', $candidate);
        }
        if (
            !is_array($parts)
            || isset($parts['scheme'])
            || isset($parts['host'])
            || ($parts['path'] ?? null) !== '/accueil'
        ) {
            return '/produits';
        }

        $query = [];
        parse_str($parts['query'] ?? '', $query);
        $allowed = [
            'q', 'pickup_location', 'pickup_date', 'return_date', 'category',
            'transmission', 'fuel', 'seats', 'budget_max', 'max_budget',
            'available_only', 'sort', 'page',
        ];
        $safeQuery = [];
        foreach ($allowed as $key) {
            if (isset($query[$key]) && is_scalar($query[$key])) {
                $safeQuery[$key] = (string) $query[$key];
            }
        }

        return '/accueil' . ($safeQuery === [] ? '' : '?' . http_build_query($safeQuery));
    }

    private function formatDate(string $value): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \RuntimeException('Une période de réservation enregistrée est invalide.');
        }

        return $date->format('d/m/Y');
    }
}
