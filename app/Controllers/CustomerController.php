<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use Vroum\Services\RecordService;
use Vroum\Support\HttpErrorResponder;
use Vroum\Support\RecordListUrl;
use Vroum\Support\View;

final class CustomerController
{
    public function __construct(private readonly RecordService $records)
    {
    }

    public function index(): void
    {
        $page = $this->records->listPage('customers', $_GET, $_SESSION['current_user'] ?? null);
        View::render('records/list', [
            'title' => 'Clients',
            'entity' => 'customers',
            'records' => $page['records'],
            'pagination' => $page,
            'listPath' => '/clients',
        ]);
    }

    public function show(string $id): void
    {
        $customerId = filter_var($id, FILTER_VALIDATE_INT);
        $record = $customerId === false
            ? null
            : $this->records->find('customers', (int) $customerId, $_SESSION['current_user'] ?? null);
        if ($record === null) {
            HttpErrorResponder::notFound();
            return;
        }

        View::render('records/show', [
            'title' => 'Détail du client',
            'entity' => 'customers',
            'record' => $record,
            'backUrl' => RecordListUrl::fromReturn('customers', $_GET['return'] ?? null),
        ]);
    }
}
