<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use Vroum\Services\RecordService;
use Vroum\Support\HttpErrorResponder;
use Vroum\Support\View;

final class ProductController
{
    public function __construct(private readonly RecordService $records)
    {
    }

    public function index(): void
    {
        $user = $_SESSION['current_user'] ?? null;
        $products = $this->records->list('products', $_GET, $user);
        if (!is_array($user) || ($user['role'] ?? null) === 'visiteur') {
            $products = array_values(array_filter(
                $products,
                static fn (array $product): bool => $product['status'] === 'disponible'
            ));
        }

        View::render('records/list', [
            'title' => 'Véhicules',
            'entity' => 'products',
            'records' => $products,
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

        View::render('records/show', [
            'title' => 'Détail du véhicule',
            'entity' => 'products',
            'record' => $record,
            'returnUrl' => $this->catalogReturnUrl($_GET['return'] ?? null),
        ]);
    }

    private function catalogReturnUrl(mixed $candidate): string
    {
        if (!is_string($candidate)) {
            return '/produits';
        }
        $parts = parse_url($candidate);
        if (
            $parts === false
            || isset($parts['scheme'])
            || isset($parts['host'])
            || ($parts['path'] ?? null) !== '/accueil'
        ) {
            return '/produits';
        }

        return $candidate;
    }
}
