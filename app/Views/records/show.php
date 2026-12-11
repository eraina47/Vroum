<?php
$prefixes = ['customers' => '/clients', 'products' => '/produits', 'orders' => '/commandes'];
$modifyPermissions = ['customers' => 'customers.modify', 'products' => 'products.modify', 'orders' => 'orders.modify'];
$deletePermissions = ['customers' => 'customers.delete', 'products' => 'products.delete', 'orders' => 'orders.delete'];
$role = is_array($currentUser ?? null) ? ($currentUser['role'] ?? null) : null;
$prefix = $prefixes[$entity];
// Un client ne peut modifier sa réservation que tant qu'elle est en attente ou confirmée ;
// un gestionnaire peut toujours ouvrir le formulaire (changement de statut).
$canModify = \Vroum\Support\Permissions::allows($role, $modifyPermissions[$entity])
    && ($entity !== 'orders'
        || \Vroum\Support\Permissions::canAccessAllRecords($role)
        || in_array($record['status'], ['en_attente', 'confirmee'], true));
$dateTimeZone = new DateTimeZone('UTC');
$rentalDays = $entity === 'orders'
    ? (int) (new DateTimeImmutable($record['pickup_date'], $dateTimeZone))->diff(
        new DateTimeImmutable($record['return_date'], $dateTimeZone)
    )->format('%a')
    : 0;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h2 mb-0"><?= \Vroum\Support\View::escape($title) ?></h1>
    <a class="btn btn-secondary"
       href="<?= \Vroum\Support\View::escape($backUrl ?? $returnUrl ?? $prefix) ?>">Retour à la liste</a>
</div>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <?php if ($entity === 'customers'): ?>
            <h2 class="h4"><?= \Vroum\Support\View::escape($record['name']) ?></h2>
            <dl class="row mt-3">
                <dt class="col-sm-3">E-mail</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['email'] ?? '—') ?></dd>
                <dt class="col-sm-3">Téléphone</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['phone'] ?? '—') ?></dd>
                <dt class="col-sm-3">Adresse</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['address'] ?? '—') ?></dd>
            </dl>
        <?php elseif ($entity === 'products'): ?>
            <p class="text-muted">
                <?= \Vroum\Support\View::escape($record['category_name']) ?>
            </p>
            <img class="img-fluid rounded mb-3"
                 src="<?= \Vroum\Support\View::escape(\Vroum\Support\View::vehicleImagePath((int) $record['id'], $record['image_path'] ?? null)) ?>"
                 alt="<?= \Vroum\Support\View::escape($record['brand'] . ' ' . $record['model']) ?>">
            <h2 class="h4">
                <?= \Vroum\Support\View::escape($record['brand']) ?>
                <?= \Vroum\Support\View::escape($record['model']) ?>
            </h2>
            <p><?= nl2br(\Vroum\Support\View::escape($record['description'] ?? '')) ?></p>
            <dl class="row">
                <dt class="col-sm-3">Année</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['year'] ?? '—') ?></dd>
                <dt class="col-sm-3">Places</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['seats'] ?? '—') ?></dd>
                <dt class="col-sm-3">Transmission</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['transmission'] ?? '—') ?></dd>
                <dt class="col-sm-3">Carburant</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['fuel'] ?? '—') ?></dd>
                <dt class="col-sm-3">Portes</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['doors'] ?? '—') ?></dd>
                <dt class="col-sm-3">Bagages</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['luggage'] ?? '—') ?></dd>
                <dt class="col-sm-3">Climatisation</dt>
                <dd class="col-sm-9">
                    <?= $record['air_conditioning'] === null
                        ? '—'
                        : ((int) $record['air_conditioning'] === 1 ? 'Oui' : 'Non') ?>
                </dd>
                <dt class="col-sm-3">Statut</dt><dd class="col-sm-9"><?= \Vroum\Support\View::escape($record['status']) ?></dd>
                <dt class="col-sm-3">Dépôt de garantie</dt>
                <dd class="col-sm-9"><?= \Vroum\Support\Money::format((int) $record['deposit_amount']) ?></dd>
            </dl>
            <p class="fs-4 fw-semibold">
                <?= \Vroum\Support\Money::format((int) $record['price_per_day']) ?> / jour
            </p>
        <?php else: ?>
            <h2 class="h4">Réservation <?= \Vroum\Support\View::escape($record['reference']) ?></h2>
            <p>Client : <?= \Vroum\Support\View::escape($record['customer_name']) ?></p>
            <?php $orderStatuses = ['en_attente' => 'En attente', 'confirmee' => 'Confirmée', 'en_cours' => 'En cours', 'terminee' => 'Terminée', 'annulee' => 'Annulée / refusée']; ?>
            <p>Statut : <?= \Vroum\Support\View::escape($orderStatuses[$record['status']] ?? $record['status']) ?></p>
            <p>
                Du <?= \Vroum\Support\View::escape($record['pickup_date']) ?>
                (<?= \Vroum\Support\View::escape($record['pickup_location']) ?>)
                au <?= \Vroum\Support\View::escape($record['return_date']) ?>
                (<?= \Vroum\Support\View::escape($record['return_location']) ?>)
            </p>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Voiture</th><th>Quantité</th><th>Prix / jour</th><th>Options</th><th class="text-end">Sous-total</th></tr></thead>
                    <tbody>
                    <?php foreach ($record['lines'] as $line): ?>
                        <?php if (!empty($line['released_at'])
                            && !\Vroum\Support\Permissions::canAccessAllRecords($role)): ?>
                            <?php continue; ?>
                        <?php endif; ?>
                        <tr>
                            <td>
                                <?= \Vroum\Support\View::escape($line['name']) ?>
                                <?php if (!empty($line['released_at'])): ?>
                                    <span class="badge text-bg-secondary">Véhicule libéré</span>
                                <?php endif; ?>
                            </td>
                            <td><?= (int) $line['quantity'] ?></td>
                            <td><?= \Vroum\Support\Money::format((int) $line['unit_price_ariary']) ?></td>
                            <td><?= \Vroum\Support\View::escape($line['rental_options'] ?: 'Aucune') ?></td>
                            <td class="text-end">
                                <?= \Vroum\Support\Money::format(((int) $line['unit_price_ariary'] * $rentalDays
                                        + (int) $line['options_total_ariary'])
                                        * (int) $line['quantity']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><th colspan="4">Total</th>
                        <th class="text-end"><?= \Vroum\Support\Money::format((int) $record['total_ariary']) ?></th></tr></tfoot>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($entity === 'orders'
            && $record['status'] === 'en_attente'
            && \Vroum\Support\Permissions::canAccessAllRecords($role)): ?>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <form method="post" action="/commandes/<?= (int) $record['id'] ?>/decision">
                    <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                    <input type="hidden" name="decision" value="confirm">
                    <button class="btn btn-primary" type="submit" data-loading="Confirmation en cours…">Confirmer</button>
                </form>
                <form method="post" action="/commandes/<?= (int) $record['id'] ?>/decision"
                      onsubmit="return confirm('Refuser cette réservation ?')">
                    <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                    <input type="hidden" name="decision" value="refuse">
                    <button class="btn btn-danger" type="submit" data-loading="Refus en cours…">Refuser</button>
                </form>
            </div>
        <?php endif; ?>
        <?php if ($entity === 'orders'
            && $record['status'] === 'en_cours'
            && \Vroum\Support\Permissions::canAccessAllRecords($role)): ?>
            <form class="d-inline" method="post"
                  action="/commandes/<?= (int) $record['id'] ?>/terminer"
                  onsubmit="return confirm('Terminer cette réservation et libérer ses voitures ?')">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <button class="btn btn-primary" type="submit" data-loading="Clôture en cours…">Terminer</button>
            </form>
        <?php endif; ?>
        <?php // En attente, la gestion utilise déjà « Refuser » : « Annuler » sert après confirmation.
        if ($entity === 'orders'
            && in_array('annulee', \Vroum\Support\OrderStatusRules::reachable($record['status'], $role), true)
            && !(\Vroum\Support\Permissions::canAccessAllRecords($role) && $record['status'] === 'en_attente')): ?>
            <form class="d-inline" method="post"
                  action="/commandes/<?= (int) $record['id'] ?>/annuler"
                  onsubmit="return confirm('Annuler cette réservation ?')">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <button class="btn btn-danger" type="submit" data-loading="Annulation en cours…">Annuler la réservation</button>
            </form>
        <?php endif; ?>
        <?php if ($canModify): ?>
            <a class="btn btn-primary" href="<?= $prefix ?>/<?= (int) $record['id'] ?>/edit">Modifier</a>
        <?php endif; ?>
        <?php if (\Vroum\Support\Permissions::allows($role, $deletePermissions[$entity])): ?>
            <form class="d-inline" method="post" action="<?= $prefix ?>/<?= (int) $record['id'] ?>/delete"
                  onsubmit="return confirm('Placer cet élément dans la corbeille ?')">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <button class="btn btn-danger" type="submit" data-loading="Suppression en cours…">Supprimer</button>
            </form>
        <?php endif; ?>

        <?php if ($entity === 'orders'): ?>
            <h3 class="h5 mt-4">Historique des statuts</h3>
            <?php if (empty($statusHistory)): ?>
                <p class="text-muted mb-0">Aucun changement de statut enregistré.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>Date (UTC)</th><th>Changement</th><th>Auteur</th></tr></thead>
                        <tbody>
                        <?php foreach ($statusHistory as $change): ?>
                            <tr>
                                <td><?= \Vroum\Support\View::escape(
                                    (new DateTimeImmutable($change['changed_at']))->format('d/m/Y H:i')
                                ) ?></td>
                                <td>
                                    <?= \Vroum\Support\View::escape($orderStatuses[$change['old_status']] ?? $change['old_status']) ?>
                                    →
                                    <?= \Vroum\Support\View::escape($orderStatuses[$change['new_status']] ?? $change['new_status']) ?>
                                </td>
                                <td><?= \Vroum\Support\View::escape($change['author_name'] ?? 'Compte inconnu') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
