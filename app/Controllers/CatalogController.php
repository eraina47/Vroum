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
        $this->renderCatalog('Toutes les voitures', true);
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
