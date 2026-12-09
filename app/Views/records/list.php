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
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h2 mb-0"><?= \Vroum\Support\View::escape($title) ?></h1>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($entity === 'orders' && !empty($isHistory)): ?>
            <a class="btn btn-outline-secondary" href="/commandes">Toutes les réservations</a>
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
?>
<?php if ($activePeriod !== null || $excludeCancelled): ?>
    <p class="text-muted" data-active-filters>
        Filtres du tableau de bord :
        <?php if ($activePeriod !== null): ?><span class="badge text-bg-secondary"><?= \Vroum\Support\View::escape($periodLabels[$activePeriod]) ?></span><?php endif; ?>
        <?php if ($excludeCancelled): ?><span class="badge text-bg-secondary">Hors réservations annulées</span><?php endif; ?>
        <a href="/commandes">Tout afficher</a>
    </p>
<?php endif; ?>
<form class="card shadow-sm mb-3" method="get" action="<?= $definition['prefix'] ?>">
    <?php if ($activePeriod !== null): ?>
        <input type="hidden" name="periode" value="<?= \Vroum\Support\View::escape($activePeriod) ?>">
    <?php endif; ?>
    <?php if ($excludeCancelled): ?>
        <input type="hidden" name="exclure_annulees" value="1">
    <?php endif; ?>
    <div class="card-body row g-2 align-items-end">
        <div class="col-md">
            <label class="form-label" for="q">Recherche</label>
            <input class="form-control" id="q" name="q" value="<?= \Vroum\Support\View::escape($_GET['q'] ?? '') ?>"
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
        <?php elseif ($entity === 'products' && !empty($categories)): ?>
            <div class="col-md-3">
                <label class="form-label" for="category">Catégorie</label>
                <select class="form-select" id="category" name="category">
                    <option value="">Toutes les catégories</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>"
                            <?= (string) ($_GET['category'] ?? '') === (string) $category['id'] ? 'selected' : '' ?>>
                            <?= \Vroum\Support\View::escape($category['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-md-2">
            <label class="form-label" for="sort">Trier par</label>
            <select class="form-select" id="sort" name="sort">
                <?php
                $sortOptions = match ($entity) {
                    'customers' => ['created_at' => 'Date', 'name' => 'Nom'],
                    'products' => ['created_at' => 'Date', 'name' => 'Modèle', 'plate_number' => 'Immatriculation', 'price_per_day' => 'Prix par jour'],
                    default => ['created_at' => 'Date', 'reference' => 'Référence', 'status' => 'Statut', 'total_cents' => 'Total'],
                };
                ?>
                <?php foreach ($sortOptions as $key => $label): ?>
                    <option value="<?= $key ?>" <?= ($_GET['sort'] ?? 'created_at') === $key ? 'selected' : '' ?>>
                        <?= $label ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-auto">
            <button class="btn btn-outline-primary" type="submit">Filtrer</button>
        </div>
    </div>
</form>
<?php if ($records === []): ?>
    <div class="alert alert-secondary" role="status">
        Aucun résultat. Modifiez la recherche ou créez un <?= $definition['singular'] ?>.
    </div>
<?php else: ?>
    <div class="table-responsive card shadow-sm">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <?php if ($entity === 'customers'): ?>
                    <th>Client</th><th>Téléphone</th><th>Adresse</th>
                <?php elseif ($entity === 'products'): ?>
                    <th>Image</th><th>Véhicule</th><th>Type</th><th>Immatriculation</th><th class="text-end">Prix / jour</th>
                <?php else: ?>
                    <th>Référence</th><th>Client</th><th>Statut</th><th class="text-end">Total</th>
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
                        <td class="text-end"><?= number_format((int) $record['price_per_day'] / 100, 2, ',', ' ') ?> €</td>
                    <?php else: ?>
                        <td><strong><?= \Vroum\Support\View::escape($record['reference']) ?></strong></td>
                        <td><?= \Vroum\Support\View::escape($record['customer_name']) ?></td>
                        <td><?= \Vroum\Support\View::escape($statuses[$record['status']] ?? $record['status']) ?></td>
                        <td class="text-end"><?= number_format((int) $record['total_cents'] / 100, 2, ',', ' ') ?> €</td>
                    <?php endif; ?>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= $definition['prefix'] ?>/<?= (int) $record['id'] ?>">Détail</a>
                        <?php
                        $rowCanModify = $canModify
                            && ($entity !== 'orders'
                                || \Vroum\Support\Permissions::canAccessAllRecords($role)
                                || in_array($record['status'], ['en_attente', 'confirmee'], true));
                        ?>
                        <?php if ($rowCanModify): ?>
                            <a class="btn btn-sm btn-outline-primary"
                               href="<?= $definition['prefix'] ?>/<?= (int) $record['id'] ?>/edit">Modifier</a>
                        <?php endif; ?>
                        <?php if ($entity === 'orders'
                            && $canModify
                            && in_array($record['status'], ['en_attente', 'confirmee', 'en_cours'], true)): ?>
                            <form class="d-inline" method="post"
                                  action="/commandes/<?= (int) $record['id'] ?>/terminer"
                                  onsubmit="return confirm('Terminer cette réservation et libérer ses voitures ?')">
                                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                <button class="btn btn-sm btn-outline-success" type="submit">Terminer</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form class="d-inline" method="post"
                                  action="<?= $definition['prefix'] ?>/<?= (int) $record['id'] ?>/delete"
                                  onsubmit="return confirm('Placer cet élément dans la corbeille ?')">
                                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
