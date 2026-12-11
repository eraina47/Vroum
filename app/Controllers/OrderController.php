<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use Vroum\Services\RecordService;
use Vroum\Support\Csrf;
use Vroum\Support\FieldValidationException;
use Vroum\Support\FlashMessage;
use Vroum\Support\ForbiddenStatusChangeException;
use Vroum\Support\HttpErrorResponder;
use Vroum\Support\Period;
use Vroum\Support\Permissions;
use Vroum\Support\RecordListUrl;
use Vroum\Support\View;

final class OrderController
{
    public function __construct(private readonly RecordService $records)
    {
    }

    public function index(): void
    {
        $filters = $_GET;
        if (!$this->validListFilters($filters)) {
            \Flight::response()->status(400);
            View::render('errors/400', ['title' => 'Filtre invalide']);
            return;
        }

        $page = $this->records->listPage('orders', $filters, $_SESSION['current_user'] ?? null);
        View::render('records/list', [
            'title' => 'Réservations',
            'entity' => 'orders',
            'records' => $page['records'],
            'pagination' => $page,
            'listPath' => '/commandes',
        ]);
    }

    public function history(): void
    {
        $user = $_SESSION['current_user'] ?? null;
        $role = is_array($user) ? ($user['role'] ?? null) : null;
        if (!Permissions::canAccessAllRecords($role)) {
            HttpErrorResponder::forbidden();
            return;
        }

        $filters = $_GET;
        $filters['history'] = true;
        if (!$this->validListFilters($filters)) {
            \Flight::response()->status(400);
            View::render('errors/400', ['title' => 'Filtre invalide']);
            return;
        }
        $page = $this->records->listPage('orders', $filters, $user);
        View::render('records/list', [
            'title' => 'Historique des réservations',
            'entity' => 'orders',
            'records' => $page['records'],
            'pagination' => $page,
            'listPath' => '/commandes/historique',
            'isHistory' => true,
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
            'title' => 'Détail de la réservation',
            'entity' => 'orders',
            'record' => $record,
            'statusHistory' => $this->records->orderStatusHistory((int) $orderId, $_SESSION['current_user'] ?? null),
            'backUrl' => RecordListUrl::fromReturn('orders', $_GET['return'] ?? null),
        ]);
    }

    public function decide(string $id): void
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

        $orderId = filter_var($id, FILTER_VALIDATE_INT);
        $record = $orderId === false ? null : $this->records->find('orders', (int) $orderId, $user);
        if ($record === null) {
            HttpErrorResponder::notFound();
            return;
        }

        $decision = $_POST['decision'] ?? null;
        if (!in_array($decision, ['confirm', 'refuse'], true)) {
            FlashMessage::set('error', 'Décision invalide.');
        } elseif ($record['status'] !== 'en_attente') {
            FlashMessage::set('error', 'Seule une réservation en attente peut être confirmée ou refusée.');
        } else {
            $this->records->changeOrderStatus(
                (int) $record['id'],
                $decision === 'confirm' ? 'confirmee' : 'annulee',
                $user
            );
            FlashMessage::set(
                'success',
                $decision === 'confirm' ? 'Réservation confirmée.' : 'Réservation refusée.'
            );
        }

        header('Location: /commandes/' . (int) $record['id'], true, 303);
        exit;
    }

    public function finish(string $id): void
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

        $orderId = filter_var($id, FILTER_VALIDATE_INT);
        $record = $orderId === false ? null : $this->records->find('orders', (int) $orderId, $user);
        if ($record === null) {
            HttpErrorResponder::notFound();
            return;
        }

        if (in_array($record['status'], ['terminee', 'annulee'], true)) {
            FlashMessage::set('error', 'Cette réservation est déjà terminée ou annulée.');
        } elseif ($record['status'] !== 'en_cours') {
            FlashMessage::set('error', 'Seule une réservation en cours peut être terminée.');
        } else {
            $this->records->changeOrderStatus((int) $record['id'], 'terminee', $user);
            FlashMessage::set('success', 'Réservation terminée. Les voitures sont de nouveau disponibles.');
        }

        header('Location: /commandes/' . (int) $record['id'], true, 303);
        exit;
    }

    /** Annulation : gestion (en attente ou confirmée) ou client (sa réservation en attente). */
    public function cancel(string $id): void
    {
        $user = $_SESSION['current_user'] ?? null;
        if (!Csrf::isValid($_POST['_csrf'] ?? null)) {
            \Flight::response()->status(400);
            View::render('errors/400', ['title' => 'Requête expirée']);
            return;
        }

        $orderId = filter_var($id, FILTER_VALIDATE_INT);
        $record = $orderId === false ? null : $this->records->find('orders', (int) $orderId, $user);
        if ($record === null) {
            HttpErrorResponder::notFound();
            return;
        }

        try {
            $this->records->changeOrderStatus((int) $record['id'], 'annulee', $user);
            FlashMessage::set('success', 'Réservation annulée.');
        } catch (ForbiddenStatusChangeException) {
            HttpErrorResponder::forbidden();
            return;
        } catch (FieldValidationException $exception) {
            FlashMessage::set('error', $exception->getMessage());
        }

        header('Location: /commandes/' . (int) $record['id'], true, 303);
        exit;
    }

    public function confirmation(string $id): void
    {
        $orderId = filter_var($id, FILTER_VALIDATE_INT);
        $record = $orderId === false
            ? null
            : $this->records->find('orders', (int) $orderId, $_SESSION['current_user'] ?? null);
        if ($record === null) {
            HttpErrorResponder::notFound();
            return;
        }

        View::render('records/order_confirmation', [
            'title' => 'Réservation confirmée',
            'reference' => $record['reference'],
            'orderId' => (int) $record['id'],
        ]);
    }

    public function dashboard(): void
    {
        $user = $_SESSION['current_user'] ?? null;
        $role = is_array($user) ? ($user['role'] ?? null) : null;
        if (!Permissions::allows($role, 'view_dashboard')) {
            HttpErrorResponder::forbidden();
            return;
        }

        $period = Period::forDashboard($_GET['periode'] ?? null);
        View::render('records/dashboard', [
            'title' => 'Tableau de bord',
            'period' => $period,
            'dashboard' => $this->records->dashboard($user, $period),
        ]);
    }

    private function isIsoDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();

        return $parsed !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $parsed->format('Y-m-d') === $date;
    }

    private function validListFilters(array $filters): bool
    {
        foreach (['from', 'to'] as $dateFilter) {
            $date = $filters[$dateFilter] ?? '';
            if ($date !== '' && (!is_string($date) || !$this->isIsoDate($date))) {
                return false;
            }
        }

        $excludeCancelled = $filters['exclude_cancelled'] ?? '';

        return $excludeCancelled === '' || $excludeCancelled === '1';
    }
}
