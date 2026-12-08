<?php
$prefixes = ['customers' => '/clients', 'products' => '/produits', 'orders' => '/commandes'];
$modifyPermissions = ['customers' => 'customers.modify', 'products' => 'products.modify', 'orders' => 'orders.modify'];
$deletePermissions = ['customers' => 'customers.delete', 'products' => 'products.delete', 'orders' => 'orders.delete'];
$role = is_array($currentUser ?? null) ? ($currentUser['role'] ?? null) : null;
$prefix = $prefixes[$entity];
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h2 mb-0"><?= \Vroum\Support\View::escape($title) ?></h1>
    <a class="btn btn-outline-secondary" href="<?= $prefix ?>">Retour à la liste</a>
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
            <p class="text-muted"><?= \Vroum\Support\View::escape($record['category_name']) ?> · <?= \Vroum\Support\View::escape($record['sku']) ?></p>
            <h2 class="h4"><?= \Vroum\Support\View::escape($record['name']) ?></h2>
            <p><?= nl2br(\Vroum\Support\View::escape($record['description'] ?? '')) ?></p>
            <p class="fs-4 fw-semibold"><?= number_format((int) $record['price_cents'] / 100, 2, ',', ' ') ?> €</p>
        <?php else: ?>
            <h2 class="h4"><?= \Vroum\Support\View::escape($record['reference']) ?></h2>
            <p>Client : <?= \Vroum\Support\View::escape($record['customer_name']) ?></p>
            <p>Statut : <?= \Vroum\Support\View::escape($record['status']) ?></p>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Produit</th><th>Quantité</th><th>Prix unitaire</th><th class="text-end">Sous-total</th></tr></thead>
                    <tbody>
                    <?php foreach ($record['lines'] as $line): ?>
                        <tr>
                            <td><?= \Vroum\Support\View::escape($line['name']) ?></td>
                            <td><?= (int) $line['quantity'] ?></td>
                            <td><?= number_format((int) $line['unit_price_cents'] / 100, 2, ',', ' ') ?> €</td>
                            <td class="text-end"><?= number_format((int) $line['unit_price_cents'] * (int) $line['quantity'] / 100, 2, ',', ' ') ?> €</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><th colspan="3">Total</th>
                        <th class="text-end"><?= number_format((int) $record['total_cents'] / 100, 2, ',', ' ') ?> €</th></tr></tfoot>
                </table>
            </div>
        <?php endif; ?>

        <?php if (\Vroum\Support\Permissions::allows($role, $modifyPermissions[$entity])): ?>
            <a class="btn btn-primary" href="<?= $prefix ?>/<?= (int) $record['id'] ?>/edit">Modifier</a>
        <?php endif; ?>
        <?php if (\Vroum\Support\Permissions::allows($role, $deletePermissions[$entity])): ?>
            <form class="d-inline" method="post" action="<?= $prefix ?>/<?= (int) $record['id'] ?>/delete"
                  onsubmit="return confirm('Placer cet élément dans la corbeille ?')">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <button class="btn btn-outline-danger" type="submit">Supprimer</button>
            </form>
        <?php endif; ?>
    </div>
</section>
