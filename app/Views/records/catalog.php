<?php
$catalogPath = !empty($isHome) ? '/accueil' : '/catalogue';
$paginationUrl = static function (int $targetPage) use ($catalogPath, $queryParams): string {
    $parameters = $queryParams;
    $parameters['page'] = $targetPage;
    return $catalogPath . '?' . http_build_query($parameters);
};
?>
<section class="hero">
    <h1><?= \Vroum\Support\View::escape($title ?? 'Catalogue des voitures') ?></h1>
    <p class="lead">Trouvez la voiture idéale, comparez les prix par jour et réservez en quelques clics.</p>
    <?php if (!empty($isHome)): ?>
        <form class="search-bar" method="get" action="/accueil">
            <label class="visually-hidden" for="catalog_q">Nom de la voiture</label>
            <input class="form-control" id="catalog_q" name="q" type="search" maxlength="120"
                   placeholder="Nom de la voiture"
                   value="<?= \Vroum\Support\View::escape($filters['q']) ?>">
            <button class="btn btn-primary" type="submit">Rechercher</button>
        </form>
    <?php endif; ?>
</section>

<?php if (!empty($filters['pickup_location'])): ?>
    <p class="small text-muted">
        Lieu de retrait souhaité : <?= \Vroum\Support\View::escape($filters['pickup_location']) ?>.
        Ce lieu sera à confirmer avec l’agence.
    </p>
<?php endif; ?>

<?php foreach ($searchErrors as $searchError): ?>
    <div class="alert alert-danger" role="alert"><?= \Vroum\Support\View::escape($searchError) ?></div>
<?php endforeach; ?>

<?php if ($searchErrors === []): ?>
    <p class="text-muted" role="status">
        <?= (int) $totalResults ?> voiture<?= (int) $totalResults === 1 ? '' : 's' ?> trouvée<?= (int) $totalResults === 1 ? '' : 's' ?>.
        <?php if ($pickupDateSelected): ?>
            Estimation pour <?= (int) $rentalDays ?> jour<?= (int) $rentalDays === 1 ? '' : 's' ?>.
        <?php endif; ?>
    </p>
<?php endif; ?>

<?php if ($searchErrors === [] && $products === []): ?>
    <div class="alert alert-secondary" role="status">
        Aucune voiture ne correspond.
        <a href="<?= $catalogPath ?>">Réinitialiser la recherche</a>
    </div>
<?php elseif ($products !== []): ?>
    <div class="row g-3">
        <?php foreach ($products as $product): ?>
            <div class="col-md-6 col-lg-4">
                <article class="card shadow-sm h-100">
                    <img class="card-img-top"
                         src="<?= \Vroum\Support\View::escape(\Vroum\Support\View::vehicleImagePath((int) $product['id'], $product['image_path'] ?? null)) ?>"
                         alt="<?= \Vroum\Support\View::escape($product['brand'] . ' ' . $product['model']) ?>"
                         style="height: 220px; object-fit: cover;" loading="lazy">
                    <div class="card-body">
                        <p class="text-muted mb-1"><?= \Vroum\Support\View::escape($product['category_name']) ?></p>
                        <h2 class="h5">
                            <?= \Vroum\Support\View::escape($product['brand']) ?>
                            <?= \Vroum\Support\View::escape($product['model']) ?>
                        </h2>
                        <p><?= \Vroum\Support\View::escape($product['description'] ?? '') ?></p>
                        <dl class="row small mb-3">
                            <dt class="col-5">Places</dt>
                            <dd class="col-7"><?= \Vroum\Support\View::escape($product['seats'] ?? '—') ?></dd>
                            <dt class="col-5">Boîte</dt>
                            <dd class="col-7"><?= \Vroum\Support\View::escape(ucfirst($product['transmission'] ?? '—')) ?></dd>
                            <dt class="col-5">Carburant</dt>
                            <dd class="col-7"><?= \Vroum\Support\View::escape(ucfirst($product['fuel'] ?? '—')) ?></dd>
                        </dl>
                        <?php if (!empty($product['is_available'])): ?>
                            <span class="badge text-bg-success">
                                Disponible
                            </span>
                        <?php else: ?>
                            <span class="badge text-bg-danger">
                                <span aria-hidden="true">!</span> Indisponible
                            </span>
                            <p class="small text-muted mt-2 mb-0">
                                <?= \Vroum\Support\View::escape($product['availability_detail'] ?? 'Indisponible') ?>
                            </p>
                        <?php endif; ?>
                        <p class="fs-5 fw-semibold mt-2 mb-0">
                            <?php if ($pickupDateSelected): ?>
                                <?= number_format((int) $product['estimated_total_cents'] / 100, 2, ',', ' ') ?> €
                                <span class="fs-6 fw-normal">total estimé</span>
                            <?php else: ?>
                                <?= number_format((int) $product['price_per_day'] / 100, 2, ',', ' ') ?> € / jour
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="card-footer bg-white border-0">
                        <?php if (($canManageAvailability ?? false) && empty($product['is_available'])): ?>
                            <form class="mb-2" method="post"
                                  action="/voitures/<?= (int) $product['id'] ?>/disponibilite">
                                <input type="hidden" name="_csrf"
                                       value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                <input type="hidden" name="return" value="home">
                                <input type="hidden" name="availability" value="available">
                                <button class="btn btn-sm btn-outline-success" type="submit">
                                    Rendre disponible
                                </button>
                            </form>
                        <?php endif; ?>
                        <?php
                        $detailParams = $queryParams;
                        $detailParams['_catalog'] = !empty($isHome) ? 'home' : 'public';
                        ?>
                        <a class="btn btn-outline-primary"
                           href="/voitures/<?= (int) $product['id'] ?>?<?= \Vroum\Support\View::escape(http_build_query($detailParams)) ?>">
                            <?= !empty($canReserve) ? 'Voir / Réserver' : 'Voir' ?>
                        </a>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?>
        <nav class="mt-4" aria-label="Pagination des voitures">
            <ul class="pagination justify-content-center">
                <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="<?= \Vroum\Support\View::escape($paginationUrl($page - 1)) ?>">Précédent</a>
                    </li>
                <?php endif; ?>
                <li class="page-item active" aria-current="page">
                    <span class="page-link"><?= (int) $page ?> / <?= (int) $pages ?></span>
                </li>
                <?php if ($page < $pages): ?>
                    <li class="page-item">
                        <a class="page-link" href="<?= \Vroum\Support\View::escape($paginationUrl($page + 1)) ?>">Suivant</a>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>
    <?php endif; ?>
<?php endif; ?>
