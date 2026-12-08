<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use Vroum\Services\RecordService;
use Vroum\Support\HttpErrorResponder;
use Vroum\Support\View;

final class OrderController
{
    public function __construct(private readonly RecordService $records)
    {
    }

    public function index(): void
    {
        View::render('records/list', [
            'title' => 'Commandes',
            'entity' => 'orders',
            'records' => $this->records->list('orders', $_GET, $_SESSION['current_user'] ?? null),
        ]);
    }

    public function show(string $id): void
    {
        $orderId = filter_var($id, FILTER_VALIDATE_INT);
        $record = $orderId === false
            ? null
            : $this->records->find('orders', (int) $orderId, $_SESSION['current_user'] ?? null);
        if ($record === null) {
            HttpErrorResponder::notFound();
            return;
        }

        View::render('records/show', [
            'title' => 'Détail de la commande',
            'entity' => 'orders',
            'record' => $record,
        ]);
    }

    public function dashboard(): void
    {
        View::render('records/dashboard', [
            'title' => 'Tableau de bord',
            'dashboard' => $this->records->dashboard($_SESSION['current_user'] ?? null),
        ]);
    }
}
