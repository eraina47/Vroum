<?php
$definitions = [
    'customers' => ['singular' => 'client', 'prefix' => '/clients', 'canView' => 'customers.view', 'canCreate' => 'customers.create', 'canModify' => 'customers.modify', 'canDelete' => 'customers.delete'],
    'products' => ['singular' => 'véhicule', 'prefix' => '/produits', 'canView' => 'products.view', 'canCreate' => 'products.create', 'canModify' => 'products.modify', 'canDelete' => 'products.delete'],
    'orders' => ['singular' => 'réservation', 'prefix' => '/commandes', 'createUrl' => '/commandes/nouveau', 'canView' => 'orders.view', 'canCreate' => 'orders.create', 'canModify' => 'orders.modify', 'canDelete' => 'orders.delete'],
];
$definition = $definitions[$entity];
$role = is_array($currentUser ?? null) ? ($currentUser['role'] ?? null) : null;
$canCreate = \Vroum\Support\Permissions::allows($role, $definition['canCreate']);
$canModify = \Vroum\Support\Permissions::allows($role, $definition['canModify']);
$canDelete = \Vroum\Support\Permissions::allows($role, $definition['canDelete']);
$statuses = ['en_attente' => 'En attente', 'confirmee' => 'Confirmée', 'en_cours' => 'En cours', 'terminee' => 'Terminée', 'annulee' => 'Annulée'];
$productStatuses = ['disponible' => 'Disponible', 'maintenance' => 'En maintenance', 'hors_service' => 'Hors service'];
$listPath = is_string($listPath ?? null) ? $listPath : $definition['prefix'];
$publicOnly = $entity === 'products' && (!is_array($currentUser ?? null) || $role === 'visiteur');
$searchValue = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
$defaultSort = match ($entity) {
    'customers', 'products' => 'name',
    default => 'ordered_at',
};
$currentSort = is_string($_GET['sort'] ?? null)
    ? $_GET['sort']
    : $defaultSort;
$defaultDirection = $entity === 'orders' ? 'desc' : 'asc';
$currentDirection = strtolower(is_string($_GET['direction'] ?? null) ? $_GET['direction'] : $defaultDirection) === 'asc'
    ? 'asc'
    : 'desc';
$sortColumns = match ($entity) {
    'customers' => ['name' => 'Client', 'phone' => 'Téléphone', 'address' => 'Adresse'],
    'products' => [
        'name' => 'Véhicule',
        'category' => 'Type',
        'plate_number' => 'Immatriculation',
        'price_per_day' => 'Prix / jour',
    ],
    default => [
        'reference' => 'Référence',
        'customer_name' => 'Client',
        'ordered_at' => 'Date',
        'status' => 'Statut',
        'total_ariary' => 'Total',
    ],
};
if (!array_key_exists($currentSort, $sortColumns)) {
    $currentSort = $defaultSort;
}
$sortUrl = static function (string $sort) use ($entity, $listPath, $currentSort, $currentDirection): string {
    $parameters = $_GET;
    $parameters['sort'] = $sort;
    $parameters['direction'] = $currentSort === $sort && $currentDirection === 'asc' ? 'desc' : 'asc';
    $parameters['page'] = 1;

    return \Vroum\Support\RecordListUrl::build($entity, $parameters, $listPath);
};
$pagination = is_array($pagination ?? null)
    ? $pagination
    : ['page' => 1, 'pages' => 1, 'total' => count($records), 'page_size' => 25];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h2 mb-0"><?= \Vroum\Support\View::escape($title) ?></h1>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($entity === 'orders' && !empty($isHistory)): ?>
            <a class="btn btn-secondary" href="/commandes">Toutes les réservations</a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <a class="btn btn-primary" href="<?= $definition['createUrl'] ?? $definition['prefix'] . '/new' ?>">
                Créer <?= $entity === 'orders' ? 'une ' : 'un ' ?>
                <?= $definition['singular'] ?>
            </a>
        <?php endif; ?>
    </div>
</div>
<?php if ($entity === 'orders' && !empty($isHistory)): ?>
    <p class="text-muted">Réservations terminées ou annulées. Elles restent consultables par la gestion.</p>
<?php endif; ?>
<?php
$periodLabels = ['jour' => 'Aujourd’hui', '7j' => '7 derniers jours', '30j' => '30 derniers jours', 'mois' => 'Mois en cours'];
$activePeriod = $entity === 'orders' && is_string($_GET['periode'] ?? null) && isset($periodLabels[$_GET['periode']])
    ? $_GET['periode'] : null;
$excludeCancelled = $entity === 'orders' && ($_GET['exclure_annulees'] ?? null) === '1';
$lateOnly = $entity === 'orders' && ($_GET['retard'] ?? null) === '1';
?>
<?php if ($activePeriod !== null || $excludeCancelled || $lateOnly): ?>
    <p class="text-muted" data-active-filters>
        Filtres du tableau de bord :
        <?php if ($activePeriod !== null): ?><span class="badge text-bg-secondary"><?= \Vroum\Support\View::escape($periodLabels[$activePeriod]) ?></span><?php endif; ?>
        <?php if ($excludeCancelled): ?><span class="badge text-bg-secondary">Hors réservations annulées</span><?php endif; ?>
        <?php if ($lateOnly): ?><span class="badge text-bg-secondary">En retard : voiture non rendue</span><?php endif; ?>
        <a href="<?= \Vroum\Support\View::escape($listPath) ?>">Tout afficher</a>
    </p>
<?php endif; ?>
<form class="card shadow-sm mb-3" method="get" action="<?= \Vroum\Support\View::escape($listPath) ?>"
      data-debounce-search>
    <?php if (isset($_GET['sort']) && is_string($_GET['sort'])): ?>
        <input type="hidden" name="sort" value="<?= \Vroum\Support\View::escape($_GET['sort']) ?>">
    <?php endif; ?>
    <?php if (isset($_GET['direction']) && is_string($_GET['direction'])): ?>
        <input type="hidden" name="direction" value="<?= \Vroum\Support\View::escape($_GET['direction']) ?>">
    <?php endif; ?>
    <?php if ($activePeriod !== null): ?>
        <input type="hidden" name="periode" value="<?= \Vroum\Support\View::escape($activePeriod) ?>">
    <?php endif; ?>
    <?php if ($excludeCancelled): ?>
        <input type="hidden" name="exclure_annulees" value="1">
    <?php endif; ?>
    <?php if ($lateOnly): ?>
        <input type="hidden" name="retard" value="1">
    <?php endif; ?>
    <div class="card-body row g-2 align-items-end">
        <div class="col-md">
            <label class="form-label" for="q">Recherche</label>
            <input class="form-control" id="q" name="q" value="<?= \Vroum\Support\View::escape($searchValue) ?>"
                   placeholder="Nom, référence, e-mail…">
        </div>
        <?php if ($entity === 'orders'): ?>
            <div class="col-md-3">
                <label class="form-label" for="status">Statut</label>
                <select class="form-select" id="status" name="status">
                    <option value="">Tous les statuts</option>
                    <?php foreach ($statuses as $key => $label): ?>
                        <option value="<?= $key ?>" <?= ($_GET['status'] ?? '') === $key ? 'selected' : '' ?>>
                            <?= $label ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="from">Du</label>
                <input class="form-control" id="from" name="from" type="date"
                       value="<?= \Vroum\Support\View::escape(is_string($_GET['from'] ?? null) ? $_GET['from'] : '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="to">Au</label>
                <input class="form-control" id="to" name="to" type="date"
                       value="<?= \Vroum\Support\View::escape(is_string($_GET['to'] ?? null) ? $_GET['to'] : '') ?>">
            </div>
            <div class="col-md-auto">
                <div class="form-check">
                    <input class="form-check-input" id="exclude_cancelled" name="exclude_cancelled"
                           type="checkbox" value="1"
                        <?= ($_GET['exclude_cancelled'] ?? '') === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="exclude_cancelled">Exclure les annulées</label>
                </div>
            </div>
        <?php elseif ($entity === 'products'): ?>
            <div class="col-md-3">
                <label class="form-label" for="status">Statut</label>
                <?php if ($publicOnly): ?>
                    <input type="hidden" name="status" value="disponible">
                    <select class="form-select" id="status" disabled>
                        <option selected>Disponible</option>
                    </select>
                <?php else: ?>
                    <select class="form-select" id="status" name="status">
                        <option value="">Tous les statuts</option>
                        <?php foreach ($productStatuses as $key => $label): ?>
                            <option value="<?= $key ?>" <?= ($_GET['status'] ?? '') === $key ? 'selected' : '' ?>>
                                <?= $label ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <?php if (!empty($categories)): ?>
            <div class="col-md-3">
                <label class="form-label" for="category">Catégorie</label>
                <select class="form-select" id="category" name="category">
                    <option value="">Toutes les catégories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>"
                            <?= is_scalar($_GET['category'] ?? null)
                                && (string) $_GET['category'] === (string) $category['id'] ? 'selected' : '' ?>>
                            <?= \Vroum\Support\View::escape($category['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        <?php endif; ?>
        <div class="col-md-auto">
            <button class="btn btn-secondary" type="submit" data-loading="Filtrage en cours…">Filtrer</button>
        </div>
    </div>
</form>
<?php if ($records === []): ?>
    <?php
    $hasActiveFilters = false;
    foreach ($_GET as $filterName => $filterValue) {
        if (!in_array($filterName, ['sort', 'direction', 'page'], true) && $filterValue !== '' && $filterValue !== []) {
            $hasActiveFilters = true;
        }
    }
    $isManager = \Vroum\Support\Permissions::canAccessAllRecords($role);
    $createHref = $definition['createUrl'] ?? $definition['prefix'] . '/new';
    $emptyAction = null;
    if ($hasActiveFilters) {
        $emptyMessage = 'Aucun résultat pour ces critères.';
        $emptyHint = 'Modifiez la recherche ou les filtres.';
        $emptyAction = ['Réinitialiser les filtres', $listPath];
    } elseif ($entity === 'orders' && !empty($isHistory)) {
        $emptyMessage = 'Aucune réservation terminée ou annulée.';
        $emptyHint = 'Elles apparaîtront ici une fois clôturées.';
        $emptyAction = ['Voir les réservations en cours', '/commandes'];
    } elseif ($entity === 'orders' && !$isManager) {
        $emptyMessage = 'Aucune réservation.';
        $emptyHint = 'Parcourez les voitures pour en réserver une.';
        $emptyAction = ['Parcourir les voitures', '/accueil'];
    } elseif ($entity === 'orders') {
        $emptyMessage = 'Aucune réservation pour le moment.';
        $emptyHint = 'Les demandes des clients apparaîtront ici dès qu’elles seront envoyées.';
        $emptyAction = $canCreate ? ['Créer une réservation', $createHref] : null;
    } elseif ($entity === 'customers') {
        $emptyMessage = 'Aucun client enregistré.';
        $emptyHint = $canCreate ? 'Créez le premier client pour commencer.' : 'Les clients apparaîtront ici après leur inscription.';
        $emptyAction = $canCreate ? ['Créer un client', $createHref] : null;
    } else {
        $emptyMessage = 'Aucun véhicule enregistré.';
        $emptyHint = $canCreate ? 'Ajoutez un véhicule pour le proposer à la location.' : 'Revenez plus tard.';
        $emptyAction = $canCreate ? ['Créer un véhicule', $createHref] : null;
    }
    ?>
    <div class="alert alert-secondary" role="status">
        <p class="mb-0"><strong><?= \Vroum\Support\View::escape($emptyMessage) ?></strong>
            <?= \Vroum\Support\View::escape($emptyHint) ?></p>
        <?php if ($emptyAction !== null): ?>
            <a class="btn btn-sm btn-primary mt-2" href="<?= \Vroum\Support\View::escape($emptyAction[1]) ?>"><?= \Vroum\Support\View::escape($emptyAction[0]) ?></a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="table-responsive card shadow-sm">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <?php if ($entity === 'customers'): ?>
                    <?php foreach ($sortColumns as $key => $label): ?>
                        <?php $active = $currentSort === $key; ?>
                        <th aria-sort="<?= $active ? ($currentDirection === 'asc' ? 'ascending' : 'descending') : 'none' ?>">
                            <a class="text-decoration-none" href="<?= \Vroum\Support\View::escape($sortUrl($key)) ?>">
                                <?= \Vroum\Support\View::escape($label) ?>
                                <?php if ($active): ?>
                                    <span aria-label="<?= $currentDirection === 'asc' ? 'croissant' : 'décroissant' ?>">
                                        <?= $currentDirection === 'asc' ? '&#9650;' : '&#9660;' ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </th>
                    <?php endforeach; ?>
                <?php elseif ($entity === 'products'): ?>
                    <th>Image</th>
                    <?php foreach ($sortColumns as $key => $label): ?>
                        <?php $active = $currentSort === $key; ?>
                        <th class="<?= $key === 'price_per_day' ? 'text-end' : '' ?>"
                            aria-sort="<?= $active ? ($currentDirection === 'asc' ? 'ascending' : 'descending') : 'none' ?>">
                            <a class="text-decoration-none" href="<?= \Vroum\Support\View::escape($sortUrl($key)) ?>">
                                <?= \Vroum\Support\View::escape($label) ?>
                                <?php if ($active): ?>
                                    <span aria-label="<?= $currentDirection === 'asc' ? 'croissant' : 'décroissant' ?>">
                                        <?= $currentDirection === 'asc' ? '&#9650;' : '&#9660;' ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </th>
                    <?php endforeach; ?>
                <?php else: ?>
                    <?php foreach ($sortColumns as $key => $label): ?>
                        <?php $active = $currentSort === $key; ?>
                        <th class="<?= $key === 'total_ariary' ? 'text-end' : '' ?>"
                            aria-sort="<?= $active ? ($currentDirection === 'asc' ? 'ascending' : 'descending') : 'none' ?>">
                            <a class="text-decoration-none" href="<?= \Vroum\Support\View::escape($sortUrl($key)) ?>">
                                <?= \Vroum\Support\View::escape($label) ?>
                                <?php if ($active): ?>
                                    <span aria-label="<?= $currentDirection === 'asc' ? 'croissant' : 'décroissant' ?>">
                                        <?= $currentDirection === 'asc' ? '&#9650;' : '&#9660;' ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </th>
                    <?php endforeach; ?>
                <?php endif; ?>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($records as $record): ?>
                <tr>
                    <?php if ($entity === 'customers'): ?>
                        <td><strong><?= \Vroum\Support\View::escape($record['name']) ?></strong><br>
                            <span class="text-muted"><?= \Vroum\Support\View::escape($record['email'] ?? '') ?></span></td>
                        <td><?= \Vroum\Support\View::escape($record['phone'] ?? '') ?></td>
                        <td><?= \Vroum\Support\View::escape($record['address'] ?? '') ?></td>
                    <?php elseif ($entity === 'products'): ?>
                        <td><img class="rounded" width="96" height="64"
                                 src="<?= \Vroum\Support\View::escape(\Vroum\Support\View::vehicleImagePath((int) $record['id'], $record['image_path'] ?? null)) ?>"
                                 alt="<?= \Vroum\Support\View::escape($record['brand'] . ' ' . $record['model']) ?>"
                                 loading="lazy"></td>
                        <td><strong><?= \Vroum\Support\View::escape($record['brand']) ?>
                                <?= \Vroum\Support\View::escape($record['model']) ?></strong></td>
                        <td><?= \Vroum\Support\View::escape($record['category_name']) ?></td>
                        <td><?= \Vroum\Support\View::escape($record['plate_number']) ?></td>
                        <td class="text-end"><?= \Vroum\Support\Money::format((int) $record['price_per_day']) ?></td>
                    <?php else: ?>
                        <td><strong><?= \Vroum\Support\View::escape($record['reference']) ?></strong></td>
                        <td><?= \Vroum\Support\View::escape($record['customer_name']) ?></td>
                        <td><?= \Vroum\Support\View::escape(
                            (new DateTimeImmutable($record['ordered_at']))->format('d/m/Y')
                        ) ?></td>
                        <td><?= \Vroum\Support\View::escape($statuses[$record['status']] ?? $record['status']) ?></td>
                        <td class="text-end"><?= \Vroum\Support\Money::format((int) $record['total_ariary']) ?></td>
                    <?php endif; ?>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-secondary"
                           href="<?= \Vroum\Support\View::escape(\Vroum\Support\RecordListUrl::detailUrl(
                               $entity,
                               (int) $record['id'],
                               $_GET,
                               $listPath
                           )) ?>">Détail</a>
                        <?php
                        $rowCanModify = $canModify
                            && ($entity !== 'orders'
                                || \Vroum\Support\Permissions::canAccessAllRecords($role)
                                || in_array($record['status'], ['en_attente', 'confirmee'], true));
                        ?>
                        <?php if ($rowCanModify): ?>
                            <a class="btn btn-sm btn-secondary"
                               href="<?= $definition['prefix'] ?>/<?= (int) $record['id'] ?>/edit">Modifier</a>
                        <?php endif; ?>
                        <?php if ($entity === 'orders'
                            && $record['status'] === 'en_cours'
                            && \Vroum\Support\Permissions::canAccessAllRecords($role)): ?>
                            <form class="d-inline" method="post"
                                  action="/commandes/<?= (int) $record['id'] ?>/terminer"
                                  onsubmit="return confirm('Terminer cette réservation et libérer ses voitures ?')">
                                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                <button class="btn btn-sm btn-secondary" type="submit" data-loading="Clôture en cours…">Terminer</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($entity === 'orders'
                            && $role === 'utilisateur'
                            && $record['status'] === 'en_attente'): ?>
                            <form class="d-inline" method="post"
                                  action="/commandes/<?= (int) $record['id'] ?>/annuler"
                                  onsubmit="return confirm('Annuler cette réservation ?')">
                                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                <button class="btn btn-sm btn-secondary" type="submit" data-loading="Annulation en cours…">Annuler la réservation</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form class="d-inline" method="post"
                                  action="<?= $definition['prefix'] ?>/<?= (int) $record['id'] ?>/delete"
                                  onsubmit="return confirm('Placer cet élément dans la corbeille ?')">
                                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                <button class="btn btn-sm btn-danger" type="submit" data-loading="Suppression en cours…">Supprimer</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php if ((int) $pagination['total'] > 0): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
        <p class="text-muted mb-0">
            <?= (int) $pagination['total'] ?> résultat<?= (int) $pagination['total'] === 1 ? '' : 's' ?>
            — page <?= (int) $pagination['page'] ?> sur <?= (int) $pagination['pages'] ?>
        </p>
        <nav aria-label="Pagination">
            <ul class="pagination mb-0">
                <li class="page-item <?= (int) $pagination['page'] <= 1 ? 'disabled' : '' ?>">
                    <?php if ((int) $pagination['page'] > 1): ?>
                        <?php $previous = $_GET; $previous['page'] = (int) $pagination['page'] - 1; ?>
                        <a class="page-link" href="<?= \Vroum\Support\View::escape(
                            \Vroum\Support\RecordListUrl::build($entity, $previous, $listPath)
                        ) ?>" aria-label="Page précédente">Précédent</a>
                    <?php else: ?>
                        <span class="page-link">Précédent</span>
                    <?php endif; ?>
                </li>
                <li class="page-item <?= (int) $pagination['page'] >= (int) $pagination['pages'] ? 'disabled' : '' ?>">
                    <?php if ((int) $pagination['page'] < (int) $pagination['pages']): ?>
                        <?php $next = $_GET; $next['page'] = (int) $pagination['page'] + 1; ?>
                        <a class="page-link" href="<?= \Vroum\Support\View::escape(
                            \Vroum\Support\RecordListUrl::build($entity, $next, $listPath)
                        ) ?>" aria-label="Page suivante">Suivant</a>
                    <?php else: ?>
                        <span class="page-link">Suivant</span>
                    <?php endif; ?>
                </li>
            </ul>
        </nav>
    </div>
<?php endif; ?>
<script>
    document.querySelectorAll('form[data-debounce-search]').forEach((form) => {
        const search = form.querySelector('input[name="q"]');
        if (!search) {
            return;
        }
        let timer;
        search.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => form.submit(), 300);
        });
    });
</script>
