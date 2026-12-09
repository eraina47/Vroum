<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use DateTimeImmutable;
use Vroum\Services\AuditLogService;
use Vroum\Support\View;

final class AuditLogController
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function index(): void
    {
        $filters = [];
        $error = null;
        $rawUserId = $_GET['user_id'] ?? '';
        if ($rawUserId !== '') {
            $userId = is_string($rawUserId) ? filter_var($rawUserId, FILTER_VALIDATE_INT) : false;
            if ($userId === false || $userId < 1) {
                $error = 'Le filtre utilisateur est invalide.';
            } else {
                $filters['user_id'] = $userId;
            }
        }

        $rawAction = $_GET['action'] ?? '';
        if ($rawAction !== '') {
            if (!is_string($rawAction) || !in_array($rawAction, AuditLogService::actions(), true)) {
                $error = 'Le filtre action est invalide.';
            } else {
                $filters['action'] = $rawAction;
            }
        }

        foreach (['from', 'to'] as $dateFilter) {
            $rawDate = $_GET[$dateFilter] ?? '';
            if ($rawDate === '') {
                continue;
            }
            if (!is_string($rawDate) || !$this->isDate($rawDate)) {
                $error = 'Les dates doivent être au format AAAA-MM-JJ.';
                continue;
            }
            $filters[$dateFilter] = $rawDate;
        }
        if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) {
            $error = 'La date de début doit précéder la date de fin.';
        }

        $rawPage = $_GET['page'] ?? '1';
        $page = is_string($rawPage) ? filter_var($rawPage, FILTER_VALIDATE_INT) : false;
        $page = $page === false ? 1 : max(1, $page);
        $result = $this->audit->search($filters, $page);
        foreach ($result['entries'] as &$entry) {
            $details = $entry['details'] === null ? null : json_decode($entry['details'], true);
            $entry['detail_labels'] = is_array($details) ? $details : [];
        }
        unset($entry);

        View::render('admin/audit_log', [
            'title' => 'Journal d’audit',
            'entries' => $result['entries'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'users' => $this->audit->users(),
            'actions' => AuditLogService::actions(),
            'error' => $error,
        ]);
    }

    private function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        return $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d') === $value;
    }
}
