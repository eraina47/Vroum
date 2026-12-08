<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use Vroum\Services\RecordService;
use Vroum\Support\View;

final class CatalogController
{
    public function __construct(private readonly RecordService $records)
    {
    }

    public function index(): void
    {
        $products = $this->records->list(
            'products',
            ['sort' => $_GET['sort'] ?? 'name', 'direction' => $_GET['direction'] ?? 'asc'],
            $_SESSION['current_user'] ?? null
        );
        $products = array_values(array_filter(
            $products,
            static fn (array $product): bool => $product['status'] === 'disponible'
        ));

        View::render('records/catalog', [
            'title' => 'Catalogue des produits',
            'products' => $products,
        ]);
    }
}
