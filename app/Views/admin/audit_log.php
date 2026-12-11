<?php

$actionLabels = [
    'login_success' => 'Connexion réussie',
    'login_failed' => 'Connexion échouée',
    'created' => 'Création',
    'updated' => 'Modification',
    'soft_deleted' => 'Suppression logique',
    'restored' => 'Restauration',
    'purge' => 'Purge',
    'role_changed' => 'Changement de rôle',
    'password_changed' => 'Changement de mot de passe',
];
$entityLabels = [
    'user' => 'Utilisateur',
    'customer' => 'Client',
    'product' => 'Véhicule',
    'order' => 'Réservation',
    'customers' => 'Client',
    'products' => 'Véhicule',
    'orders' => 'Réservation',
];
$query = array_filter($filters, static fn (mixed $value): bool => $value !== '' && $value !== null);
?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-3">Journal d’audit</h1>
        <?php if ($error !== null): ?>
            <p class="alert alert-danger"><?= \Vroum\Support\View::escape($error) ?></p>
        <?php endif; ?>
        <form method="get" action="/admin/journal" class="row g-3 mb-4">
            <div class="col-md-3">
                <label class="form-label" for="audit-user">Utilisateur</label>
                <select class="form-select" id="audit-user" name="user_id">
                    <option value="">Tous</option>
                    <?php foreach ($users as $account): ?>
                        <option value="<?= (int) $account['id'] ?>"
                            <?= (string) ($filters['user_id'] ?? '') === (string) $account['id'] ? 'selected' : '' ?>>
                            <?= \Vroum\Support\View::escape($account['display_name']) ?>
                            (<?= \Vroum\Support\View::escape($account['email']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="audit-action">Action</label>
                <select class="form-select" id="audit-action" name="action">
                    <option value="">Toutes</option>
                    <?php foreach ($actions as $action): ?>
                        <option value="<?= \Vroum\Support\View::escape($action) ?>"
                            <?= ($filters['action'] ?? '') === $action ? 'selected' : '' ?>>
                            <?= \Vroum\Support\View::escape($actionLabels[$action] ?? $action) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="audit-from">Du</label>
                <input class="form-control" id="audit-from" type="date" name="from"
                       value="<?= \Vroum\Support\View::escape($filters['from'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="audit-to">Au</label>
                <input class="form-control" id="audit-to" type="date" name="to"
                       value="<?= \Vroum\Support\View::escape($filters['to'] ?? '') ?>">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button class="btn btn-primary" type="submit" data-loading="Filtrage en cours…">Filtrer</button>
            </div>
        </form>

        <p><?= (int) $total ?> événement(s) — page <?= (int) $page ?> sur <?= (int) $pages ?></p>
        <?php if ($entries === []): ?>
            <p class="text-muted">
                Aucun événement pour ces filtres. Élargissez la période ou
                <a href="/admin/journal">réinitialisez les filtres</a>.
            </p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                    <tr>
                        <th>Date</th>
                        <th>Utilisateur</th>
                        <th>Action</th>
                        <th>Élément</th>
                        <th>Détails</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($entries as $entry): ?>
                        <?php
                        $details = [];
                        foreach ($entry['detail_labels'] as $key => $value) {
                            $detailLabels = [
                                'role_from' => 'Ancien rôle',
                                'role_to' => 'Nouveau rôle',
                            ];
                            $details[] = ($detailLabels[$key] ?? $key) . ' : ' . (string) $value;
                        }
                        ?>
                        <tr>
                            <td><?= \Vroum\Support\View::escape($entry['created_at']) ?></td>
                            <td><?= \Vroum\Support\View::escape($entry['actor_name'] ?? 'Compte supprimé / inconnu') ?></td>
                            <td><?= \Vroum\Support\View::escape($actionLabels[$entry['action']] ?? $entry['action']) ?></td>
                            <td>
                                <?= \Vroum\Support\View::escape($entityLabels[$entry['entity_type']] ?? $entry['entity_type']) ?>
                                #<?= (int) $entry['entity_id'] ?>
                            </td>
                            <td><?= \Vroum\Support\View::escape(implode(', ', $details)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if ($pages > 1): ?>
            <nav aria-label="Pagination du journal">
                <ul class="pagination">
                    <?php $previousQuery = http_build_query($query + ['page' => max(1, $page - 1)]); ?>
                    <?php $nextQuery = http_build_query($query + ['page' => min($pages, $page + 1)]); ?>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="/admin/journal?<?= \Vroum\Support\View::escape($previousQuery) ?>">Précédent</a>
                    </li>
                    <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="/admin/journal?<?= \Vroum\Support\View::escape($nextQuery) ?>">Suivant</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
</section>
