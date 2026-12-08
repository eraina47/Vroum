<?php
$catalogPath = !empty($isHome) ? '/accueil' : '/catalogue';
$paginationUrl = static function (int $targetPage) use ($catalogPath, $queryParams): string {
    $parameters = $queryParams;
    $parameters['page'] = $targetPage;
    return $catalogPath . '?' . http_build_query($parameters);
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h2 mb-0"><?= \Vroum\Support\View::escape($title ?? 'Catalogue des voitures') ?></h1>
</div>
<<<<<<< HEAD

<?php if (!empty($isHome)): ?>
    <form class="input-group mb-4" method="get" action="/accueil">
        <label class="visually-hidden" for="catalog_q">Nom de la voiture</label>
        <input class="form-control" id="catalog_q" name="q" type="search" maxlength="120"
               placeholder="Nom de la voiture"
               value="<?= \Vroum\Support\View::escape($filters['q']) ?>">
        <button class="btn btn-primary" type="submit">Rechercher</button>
    </form>
<?php endif; ?>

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
=======
<?php if (!empty($catalogSearch)): ?>
    <form class="card shadow-sm mb-4" method="get" action="/accueil">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label" for="q">Marque ou modèle</label>
                    <input class="form-control" id="q" name="q" maxlength="120"
                           value="<?= \Vroum\Support\View::escape($formValues['q']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="pickup_location">Lieu de retrait</label>
                    <input class="form-control" id="pickup_location" name="pickup_location" maxlength="250"
                           value="<?= \Vroum\Support\View::escape($formValues['pickup_location']) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="pickup_date">Date de départ</label>
                    <input class="form-control" id="pickup_date" name="pickup_date" type="date"
                           value="<?= \Vroum\Support\View::escape($formValues['pickup_date']) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="return_date">Date de retour</label>
                    <input class="form-control" id="return_date" name="return_date" type="date"
                           value="<?= \Vroum\Support\View::escape($formValues['return_date']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="category">Catégorie</label>
                    <select class="form-select" id="category" name="category">
                        <option value="">Toutes les catégories</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>"
                                <?= $formValues['category'] === (string) $category['id'] ? 'selected' : '' ?>>
                                <?= \Vroum\Support\View::escape($category['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="transmission">Boîte</label>
                    <select class="form-select" id="transmission" name="transmission">
                        <option value="">Toutes</option>
                        <option value="manuelle" <?= $formValues['transmission'] === 'manuelle' ? 'selected' : '' ?>>Manuelle</option>
                        <option value="automatique" <?= $formValues['transmission'] === 'automatique' ? 'selected' : '' ?>>Automatique</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="fuel">Carburant</label>
                    <select class="form-select" id="fuel" name="fuel">
                        <option value="">Tous</option>
                        <?php foreach (['essence' => 'Essence', 'diesel' => 'Diesel', 'hybride' => 'Hybride', 'électrique' => 'Électrique'] as $value => $label): ?>
                            <option value="<?= \Vroum\Support\View::escape($value) ?>"
                                <?= $formValues['fuel'] === $value ? 'selected' : '' ?>>
                                <?= \Vroum\Support\View::escape($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="seats">Places</label>
                    <input class="form-control" id="seats" name="seats" type="number" min="1" max="100"
                           value="<?= \Vroum\Support\View::escape($formValues['seats']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="budget_max">Budget max (€)</label>
                    <input class="form-control" id="budget_max" name="budget_max" type="number" min="0" step="0.01"
                           value="<?= \Vroum\Support\View::escape($formValues['budget_max']) ?>">
                    <div class="form-text">
                        <?= $rentalDays === null ? 'Prix maximum par jour sans dates.' : 'Budget total estimé pour ' . $rentalDays . ' jour(s).' ?>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="sort">Trier par</label>
                    <select class="form-select" id="sort" name="sort">
                        <option value="name" <?= in_array($formValues['sort'], ['', 'name'], true) ? 'selected' : '' ?>>Nom</option>
                        <option value="price_asc" <?= $formValues['sort'] === 'price_asc' ? 'selected' : '' ?>>Prix croissant</option>
                        <option value="price_desc" <?= $formValues['sort'] === 'price_desc' ? 'selected' : '' ?>>Prix décroissant</option>
                        <option value="recent" <?= $formValues['sort'] === 'recent' ? 'selected' : '' ?>>Plus récent</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <div class="form-check">
                        <input class="form-check-input" id="available_only" name="available_only" type="checkbox" value="1"
                            <?= in_array($formValues['available_only'], ['1', 'on'], true) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="available_only">Disponibles seulement</label>
                    </div>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-primary" type="submit">Rechercher</button>
                    <a class="btn btn-outline-secondary" href="/accueil">Réinitialiser</a>
                </div>
            </div>
        </div>
    </form>
    <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger" role="alert"><?= \Vroum\Support\View::escape($error) ?></div>
    <?php endforeach; ?>
    <?php if ($pickupLocation !== ''): ?>
        <p class="text-muted">Lieu de retrait demandé : <?= \Vroum\Support\View::escape($pickupLocation) ?></p>
    <?php endif; ?>
    <p class="text-muted"><?= (int) $totalProducts ?> voiture(s) trouvée(s)</p>
<?php endif; ?>
<?php if ($products === []): ?>
    <?php if (!empty($catalogSearch)): ?>
        <div class="alert alert-secondary" role="status">
            Aucune voiture ne correspond.
            <a href="/accueil">Réinitialiser la recherche</a>
        </div>
    <?php else: ?>
        <div class="alert alert-secondary" role="status">Le catalogue est vide pour le moment.</div>
    <?php endif; ?>
<?php else: ?>
>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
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
<<<<<<< HEAD
                        <?php if (!empty($product['is_available'])): ?>
=======
                        <?php $isAvailable = array_key_exists('is_available', $product)
                            ? !empty($product['is_available'])
                            : !empty($product['is_available_today']); ?>
                        <?php if ($isAvailable): ?>
>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
                            <span class="badge text-bg-success">
                                <span aria-hidden="true">✓</span> Disponible
                            </span>
                        <?php else: ?>
                            <span class="badge text-bg-danger">
                                <span aria-hidden="true">!</span> Indisponible
                            </span>
                            <?php if (($product['rental_days'] ?? null) === null && !empty($product['availability_detail'])): ?>
                                <p class="small text-muted mt-2 mb-0">
                                    <?= \Vroum\Support\View::escape($product['availability_detail'] ?? 'Indisponible') ?>
                                </p>
                            <?php endif; ?>
                        <?php endif; ?>
<<<<<<< HEAD
                        <p class="fs-5 fw-semibold mt-2 mb-0">
                            <?php if ($pickupDateSelected): ?>
                                <?= number_format((int) $product['estimated_total_cents'] / 100, 2, ',', ' ') ?> €
                                <span class="fs-6 fw-normal">total estimé</span>
=======
                        <p class="fs-5 fw-semibold mb-0">
                            <?php if (($product['estimated_total_cents'] ?? null) !== null): ?>
                                <?= number_format((int) $product['estimated_total_cents'] / 100, 2, ',', ' ') ?> € estimés
                                <span class="d-block small fw-normal text-muted">
                                    <?= (int) $product['rental_days'] ?> jour(s) ·
                                    <?= number_format((int) $product['price_per_day'] / 100, 2, ',', ' ') ?> € / jour
                                </span>
>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
                            <?php else: ?>
                                <?= number_format((int) $product['price_per_day'] / 100, 2, ',', ' ') ?> € / jour
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="card-footer bg-white border-0">
                        <?php
                        $detailParams = $queryParams;
                        $detailParams['_catalog'] = !empty($isHome) ? 'home' : 'public';
                        ?>
                        <a class="btn btn-outline-primary"
<<<<<<< HEAD
                           href="/produits/<?= (int) $product['id'] ?>?<?= \Vroum\Support\View::escape(http_build_query($detailParams)) ?>">
=======
                           href="/produits/<?= (int) $product['id'] ?><?= !empty($catalogSearch) ? '?' . \Vroum\Support\View::escape(http_build_query(['return' => $returnUrl])) : '' ?>">
>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
                            <?= !empty($canReserve) ? 'Voir / Réserver' : 'Voir' ?>
                        </a>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
<<<<<<< HEAD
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
=======
    <?php if (!empty($catalogSearch) && $pages > 1): ?>
        <nav class="mt-4" aria-label="Pagination du catalogue">
            <ul class="pagination justify-content-center">
                <?php
                $visiblePages = range(max(1, $page - 2), min($pages, $page + 2));
                $previousPage = $pageQuery;
                $previousPage['page'] = $page - 1;
                $nextPage = $pageQuery;
                $nextPage['page'] = $page + 1;
                ?>
                <li class="page-item <?= $page === 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="/accueil?<?= \Vroum\Support\View::escape(http_build_query($previousPage)) ?>"
                        <?= $page === 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>>Précédent</a>
                </li>
                <?php foreach ($visiblePages as $pageNumber): ?>
                    <?php $pageLink = $pageQuery; $pageLink['page'] = $pageNumber; ?>
                    <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                        <a class="page-link" href="/accueil?<?= \Vroum\Support\View::escape(http_build_query($pageLink)) ?>"
                            <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>>
                            <?= $pageNumber ?>
                        </a>
                    </li>
                <?php endforeach; ?>
                <li class="page-item <?= $page === $pages ? 'disabled' : '' ?>">
                    <a class="page-link" href="/accueil?<?= \Vroum\Support\View::escape(http_build_query($nextPage)) ?>"
                        <?= $page === $pages ? 'aria-disabled="true" tabindex="-1"' : '' ?>>Suivant</a>
                </li>
>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
            </ul>
        </nav>
    <?php endif; ?>
<?php endif; ?>
