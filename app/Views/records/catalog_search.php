<div class="mb-4">
    <h1 class="h2 mb-3"><?= \Vroum\Support\View::escape($title) ?></h1>
    <form class="input-group" method="get" action="/accueil/recherche">
        <label class="visually-hidden" for="q">Nom de la voiture</label>
        <input class="form-control" id="q" name="q" type="search" maxlength="120"
               placeholder="Nom de la voiture"
               value="<?= \Vroum\Support\View::escape($filters['q']) ?>">
        <button class="btn btn-primary" type="submit" data-loading="Recherche en cours…">Rechercher</button>
    </form>
</div>

<?php foreach ($searchErrors as $searchError): ?>
    <div class="alert alert-danger" role="alert"><?= \Vroum\Support\View::escape($searchError) ?></div>
<?php endforeach; ?>

<?php if ($filters['q'] === '' && $searchErrors === []): ?>
    <p class="text-muted">Saisissez le nom d’une voiture pour lancer la recherche.</p>
<?php elseif ($searchErrors === []): ?>
    <p class="text-muted" role="status">
        <?= (int) $totalResults ?> voiture<?= (int) $totalResults === 1 ? '' : 's' ?> trouvée<?= (int) $totalResults === 1 ? '' : 's' ?>.
    </p>
    <?php if ($products === []): ?>
        <p class="text-muted" role="status">
            Aucune voiture ne correspond à cette recherche. Essayez un autre nom ou
            <a href="/accueil">parcourez toutes les voitures</a>.
        </p>
    <?php else: ?>
        <div class="list-group">
            <?php foreach ($products as $product): ?>
                <?php
                $detailParams = ['_catalog' => 'home', 'q' => $filters['q']];
                $detailUrl = '/voitures/' . (int) $product['id'] . '?' . http_build_query($detailParams);
                ?>
                <a class="list-group-item list-group-item-action d-flex align-items-center gap-3"
                   href="<?= \Vroum\Support\View::escape($detailUrl) ?>">
                    <img src="<?= \Vroum\Support\View::escape(\Vroum\Support\View::vehicleImagePath((int) $product['id'], $product['image_path'] ?? null)) ?>"
                         alt="" style="width: 96px; height: 64px; object-fit: cover;" loading="lazy">
                    <span class="fw-semibold">
                        <?= \Vroum\Support\View::escape($product['brand']) ?>
                        <?= \Vroum\Support\View::escape($product['model']) ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($pages > 1): ?>
            <nav class="mt-4" aria-label="Pagination des résultats">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                        <?php $previousParams = $queryParams; $previousParams['page'] = $page - 1; ?>
                        <li class="page-item">
                            <a class="page-link" href="/accueil/recherche?<?= \Vroum\Support\View::escape(http_build_query($previousParams)) ?>">Précédent</a>
                        </li>
                    <?php endif; ?>
                    <li class="page-item active" aria-current="page">
                        <span class="page-link"><?= (int) $page ?> / <?= (int) $pages ?></span>
                    </li>
                    <?php if ($page < $pages): ?>
                        <?php $nextParams = $queryParams; $nextParams['page'] = $page + 1; ?>
                        <li class="page-item">
                            <a class="page-link" href="/accueil/recherche?<?= \Vroum\Support\View::escape(http_build_query($nextParams)) ?>">Suivant</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
