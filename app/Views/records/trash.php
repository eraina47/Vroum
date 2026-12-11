<?php
$prefixes = ['customers' => '/clients', 'products' => '/produits', 'orders' => '/commandes'];
$canPurge = $canPurge ?? false;
?>
<h1 class="h2 mb-3">Corbeille</h1>
<?php if ($records === []): ?>
    <div class="alert alert-secondary" role="status">
        <strong>La corbeille est vide.</strong>
        Les clients, véhicules et réservations supprimés apparaîtront ici et pourront être restaurés.
    </div>
<?php else: ?>
    <div class="table-responsive card shadow-sm">
        <table class="table align-middle mb-0">
            <thead><tr><th>Type</th><th>Élément</th><th>Supprimé le</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($records as $record): ?>
                <?php
                $label = match ($record['entity']) {
                    'customers' => $record['name'],
                    'products' => $record['brand'] . ' ' . $record['model'],
                    default => $record['reference'],
                };
                ?>
                <tr>
                    <td><?= \Vroum\Support\View::escape(['customers' => 'Client', 'products' => 'Véhicule', 'orders' => 'Réservation'][$record['entity']]) ?></td>
                    <td><?= \Vroum\Support\View::escape($label) ?></td>
                    <td><?= \Vroum\Support\View::escape($record['supprime_le']) ?></td>
                    <td>
                        <form method="post" action="<?= $prefixes[$record['entity']] ?>/<?= (int) $record['id'] ?>/restore">
                            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                            <button class="btn btn-sm btn-secondary" type="submit" data-loading="Restauration en cours…">Restaurer</button>
                        </form>
                        <?php if ($canPurge): ?>
                            <form class="d-inline" method="post"
                                  action="/corbeille/<?= \Vroum\Support\View::escape(basename($prefixes[$record['entity']])) ?>/<?= (int) $record['id'] ?>/purge"
                                  onsubmit="return confirm('Supprimer définitivement cet élément ? Cette action est irréversible.') && confirm('Dernière confirmation : l’élément sera effacé pour toujours. Continuer ?')">
                                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                <input type="hidden" name="confirm_irreversible" value="1">
                                <input type="hidden" name="confirmation" value="SUPPRIMER">
                                <button class="btn btn-sm btn-danger" type="submit" data-loading="Suppression définitive en cours…">Supprimer</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
