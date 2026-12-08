<?php

declare(strict_types=1);

namespace Vroum\Controllers;

use InvalidArgumentException;
use Vroum\Services\RecordService;
use Vroum\Support\Csrf;
use Vroum\Support\FlashMessage;
use Vroum\Support\HttpErrorResponder;
use Vroum\Support\View;

final class RecordController
{
    private const DEFINITIONS = [
        'customers' => ['title' => 'client', 'plural' => 'Clients', 'prefix' => '/clients'],
        'products' => ['title' => 'véhicule', 'plural' => 'Véhicules', 'prefix' => '/produits'],
        'orders' => ['title' => 'commande', 'plural' => 'Commandes', 'prefix' => '/commandes'],
    ];

    public function __construct(private readonly RecordService $records)
    {
    }

    public function createForm(string $entity): void
    {
        $entity = $this->validEntity($entity);
        $this->renderForm($entity, [], true);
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
            $this->renderForm($entity, $_POST, true, $exception->getMessage());
            return;
        }

        FlashMessage::set('success', self::DEFINITIONS[$entity]['title'] . ' créé avec succès.');
        $this->redirect(self::DEFINITIONS[$entity]['prefix'] . '/' . $id);
    }

    public function editForm(string $entity, string $id): void
    {
        $entity = $this->validEntity($entity);
        $record = $this->find($entity, $id);
        if ($record === null) {
            HttpErrorResponder::notFound();
            return;
        }
        $this->renderForm($entity, $record, false);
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
        } catch (InvalidArgumentException $exception) {
            \Flight::response()->status(422);
            $this->renderForm($entity, array_merge($record, $_POST), false, $exception->getMessage(), (int) $id);
            return;
        }
        if (!$updated) {
            HttpErrorResponder::notFound();
            return;
        }

        FlashMessage::set('success', self::DEFINITIONS[$entity]['title'] . ' modifié avec succès.');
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

        FlashMessage::set('success', self::DEFINITIONS[$entity]['title'] . ' placé dans la corbeille.');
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
        if ($recordId === false || !$this->records->restore($entity, (int) $recordId, $this->currentUser())) {
            HttpErrorResponder::notFound();
            return;
        }

        FlashMessage::set('success', self::DEFINITIONS[$entity]['title'] . ' restauré.');
        $this->redirect('/corbeille');
    }

    public function trash(): void
    {
        View::render('records/trash', [
            'title' => 'Corbeille',
            'records' => $this->records->trash($this->currentUser()),
        ]);
    }

    private function renderForm(
        string $entity,
        array $record,
        bool $isNew,
        ?string $error = null,
        ?int $id = null
    ): void {
        View::render('records/form', array_merge(
            [
                'title' => ($isNew ? 'Créer un ' : 'Modifier un ') . self::DEFINITIONS[$entity]['title'],
                'entity' => $entity,
                'record' => $record,
                'isNew' => $isNew,
                'recordId' => $id,
                'error' => $error,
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
