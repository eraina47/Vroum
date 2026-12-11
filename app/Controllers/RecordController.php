<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use InvalidArgumentException;
use Vroum\Services\RecordService;
use Vroum\Support\Csrf;
use Vroum\Support\FieldValidationException;
use Vroum\Support\FlashMessage;
use Vroum\Support\ForbiddenStatusChangeException;
use Vroum\Support\HttpErrorResponder;
use Vroum\Support\Permissions;
use Vroum\Support\TrashActionRefusedException;
use Vroum\Support\View;

final class RecordController
{
    private const DEFINITIONS = [
        'customers' => ['title' => 'client', 'plural' => 'Clients', 'prefix' => '/clients'],
        'products' => ['title' => 'véhicule', 'plural' => 'Véhicules', 'prefix' => '/produits'],
        'orders' => ['title' => 'réservation', 'plural' => 'Réservations', 'prefix' => '/commandes'],
    ];

    private const SLUGS = ['clients' => 'customers', 'produits' => 'products', 'commandes' => 'orders'];

    private const PURGE_CONFIRMATION_WORD = 'SUPPRIMER';

    public function __construct(private readonly RecordService $records)
    {
    }

    public function createForm(string $entity): void
    {
        $entity = $this->validEntity($entity);
        $record = [];
        if ($entity === 'orders') {
            $rawProductId = $_GET['product_id'] ?? null;
            $productId = is_string($rawProductId) || is_int($rawProductId)
                ? filter_var($rawProductId, FILTER_VALIDATE_INT)
                : false;
            if ($productId !== false && $productId > 0) {
                $record = ['product_id' => [(string) $productId]];
            }
        }
        $this->renderForm($entity, $record, true);
    }

    public function create(string $entity): void
    {
        $entity = $this->validEntity($entity);
        if (!$this->validateCsrf()) {
            $this->csrfError();
            return;
        }

        try {
            $id = $this->records->create($entity, $_POST, $this->currentUser());
        } catch (InvalidArgumentException $exception) {
            \Flight::response()->status(422);
            $fieldErrors = $exception instanceof FieldValidationException
                ? [$exception->field => $exception->getMessage()]
                : [];
            $this->renderForm(
                $entity,
                $_POST,
                true,
                $fieldErrors === [] ? $exception->getMessage() : null,
                null,
                $fieldErrors
            );
            return;
        }

        $createdMessage = $entity === 'orders'
            ? 'Réservation créée avec succès.'
            : ucfirst(self::DEFINITIONS[$entity]['title']) . ' créé avec succès.';
        FlashMessage::set('success', $createdMessage);
        $this->redirect($entity === 'orders'
            ? '/commandes/' . $id . '/confirmation'
            : self::DEFINITIONS[$entity]['prefix'] . '/' . $id);
    }

    public function editForm(string $entity, string $id): void
    {
        $entity = $this->validEntity($entity);
        $record = $this->find($entity, $id);
        if ($record === null) {
            HttpErrorResponder::notFound();
            return;
        }
        if ($entity === 'orders') {
            $record['persisted_status'] = $record['status'];
        }
        $this->renderForm($entity, $record, false, null, (int) $record['id']);
    }

    public function update(string $entity, string $id): void
    {
        $entity = $this->validEntity($entity);
        if (!$this->validateCsrf()) {
            $this->csrfError();
            return;
        }
        $record = $this->find($entity, $id);
        if ($record === null) {
            HttpErrorResponder::notFound();
            return;
        }

        try {
            $updated = $this->records->update($entity, (int) $id, $_POST, $this->currentUser());
        } catch (ForbiddenStatusChangeException) {
            HttpErrorResponder::forbidden();
            return;
        } catch (InvalidArgumentException $exception) {
            \Flight::response()->status(422);
            $fieldErrors = $exception instanceof FieldValidationException
                ? [$exception->field => $exception->getMessage()]
                : [];
            // La saisie de l'utilisateur est conservée ; l'état enregistré reste disponible
            // pour l'affichage (lignes, total, statut qui verrouille les dates).
            $values = array_merge($record, $_POST);
            if ($entity === 'orders') {
                $values['persisted_status'] = $record['status'];
            }
            $this->renderForm(
                $entity,
                $values,
                false,
                $fieldErrors === [] ? $exception->getMessage() : null,
                (int) $id,
                $fieldErrors
            );
            return;
        }
        if (!$updated) {
            HttpErrorResponder::notFound();
            return;
        }

        FlashMessage::set(
            'success',
            $entity === 'orders'
                ? 'Réservation modifiée avec succès.'
                : ucfirst(self::DEFINITIONS[$entity]['title']) . ' modifié avec succès.'
        );
        $this->redirect(self::DEFINITIONS[$entity]['prefix'] . '/' . (int) $id);
    }

    public function delete(string $entity, string $id): void
    {
        $entity = $this->validEntity($entity);
        if (!$this->validateCsrf()) {
            $this->csrfError();
            return;
        }
        $recordId = filter_var($id, FILTER_VALIDATE_INT);
        if ($recordId === false || !$this->records->softDelete($entity, (int) $recordId, $this->currentUser())) {
            HttpErrorResponder::notFound();
            return;
        }

        FlashMessage::set(
            'success',
            $entity === 'orders'
                ? 'Réservation placée dans la corbeille.'
                : ucfirst(self::DEFINITIONS[$entity]['title']) . ' placé dans la corbeille.'
        );
        $this->redirect(self::DEFINITIONS[$entity]['prefix']);
    }

    public function restore(string $entity, string $id): void
    {
        $entity = $this->validEntity($entity);
        if (!$this->validateCsrf()) {
            $this->csrfError();
            return;
        }
        $recordId = filter_var($id, FILTER_VALIDATE_INT);
        if ($recordId === false) {
            HttpErrorResponder::notFound();
            return;
        }
        try {
            $restored = $this->records->restore($entity, (int) $recordId, $this->currentUser());
        } catch (TrashActionRefusedException $exception) {
            FlashMessage::set('error', $exception->getMessage());
            $this->redirect('/corbeille');
        }
        if (!$restored) {
            HttpErrorResponder::notFound();
            return;
        }

        FlashMessage::set(
            'success',
            $entity === 'orders'
                ? 'Réservation restaurée.'
                : ucfirst(self::DEFINITIONS[$entity]['title']) . ' restauré.'
        );
        $this->redirect('/corbeille');
    }

    public function trash(): void
    {
        $user = $this->currentUser();
        View::render('records/trash', [
            'title' => 'Corbeille',
            'records' => $this->records->trash($user),
            'canPurge' => Permissions::allows($user['role'] ?? null, 'purge_trash'),
        ]);
    }

    /**
     * Suppression définitive (administrateur). Double confirmation exigée côté serveur :
     * case « irréversible » cochée ET mot SUPPRIMER saisi, en plus de la boîte confirm() du navigateur.
     */
    public function purge(string $slug, string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->csrfError();
            return;
        }
        $entity = self::SLUGS[$slug] ?? null;
        $recordId = filter_var($id, FILTER_VALIDATE_INT);
        if ($entity === null || $recordId === false) {
            HttpErrorResponder::notFound();
            return;
        }

        $typed = $_POST['confirmation'] ?? null;
        $confirmed = ($_POST['confirm_irreversible'] ?? null) === '1'
            && is_string($typed)
            && trim($typed) === self::PURGE_CONFIRMATION_WORD;
        if (!$confirmed) {
            FlashMessage::set(
                'error',
                'Suppression définitive annulée : cochez la case de confirmation et saisissez '
                . self::PURGE_CONFIRMATION_WORD . '.'
            );
            $this->redirect('/corbeille');
        }

        try {
            $purged = $this->records->purge($entity, (int) $recordId, $this->currentUser());
        } catch (TrashActionRefusedException $exception) {
            FlashMessage::set('error', $exception->getMessage());
            $this->redirect('/corbeille');
        }
        if (!$purged) {
            FlashMessage::set('error', 'Cet élément n’est pas dans la corbeille : suppression définitive impossible.');
            $this->redirect('/corbeille');
        }

        FlashMessage::set(
            'success',
            ($entity === 'orders' ? 'Réservation supprimée' : ucfirst(self::DEFINITIONS[$entity]['title']) . ' supprimé')
            . ' définitivement.'
        );
        $this->redirect('/corbeille');
    }

    private function renderForm(
        string $entity,
        array $record,
        bool $isNew,
        ?string $error = null,
        ?int $id = null,
        array $fieldErrors = []
    ): void {
        if ($entity === 'orders' && $isNew && empty($record['idempotency_key'])) {
            $record['idempotency_key'] = bin2hex(random_bytes(32));
        }
        View::render('records/form', array_merge(
            [
                'title' => $entity === 'orders'
                    ? ($isNew ? 'Créer une réservation' : 'Modifier une réservation')
                    : ($isNew ? 'Créer un ' : 'Modifier un ') . self::DEFINITIONS[$entity]['title'],
                'entity' => $entity,
                'record' => $record,
                'isNew' => $isNew,
                'recordId' => $id,
                'error' => $error,
                'fieldErrors' => $fieldErrors,
            ],
            $this->records->formOptions($entity, $this->currentUser())
        ));
    }

    private function find(string $entity, string $id): ?array
    {
        $recordId = filter_var($id, FILTER_VALIDATE_INT);

        return $recordId === false
            ? null
            : $this->records->find($entity, (int) $recordId, $this->currentUser());
    }

    private function validEntity(string $entity): string
    {
        if (!isset(self::DEFINITIONS[$entity])) {
            throw new InvalidArgumentException('Type de fiche inconnu.');
        }

        return $entity;
    }

    private function currentUser(): ?array
    {
        $user = $_SESSION['current_user'] ?? null;

        return is_array($user) ? $user : null;
    }

    private function validateCsrf(): bool
    {
        return Csrf::isValid($_POST['_csrf'] ?? null);
    }

    private function csrfError(): void
    {
        \Flight::response()->status(400);
        View::render('errors/400', ['title' => 'Requête expirée']);
    }

    private function redirect(string $path): never
    {
        header('Location: ' . $path, true, 303);
        exit;
    }
}
