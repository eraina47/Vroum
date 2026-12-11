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
    <p class="lead"><?= \Vroum\Support\View::escape(t('catalog.lead')) ?></p>
</section>

<?php if (!empty($isHome)): ?>
    <?php
    $e = static fn (mixed $value): string => \Vroum\Support\View::escape($value);
    $selected = static fn (string $key, string $value): string => (string) $filters[$key] === $value ? ' selected' : '';
    ?>
    <form class="card card-body mb-4" id="catalog-search" method="get" action="/accueil" aria-label="Recherche de voitures">
        <div class="row g-3">
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="catalog_q">Nom de la voiture</label>
                <input class="form-control" id="catalog_q" name="q" type="search" maxlength="120"
                       data-debounce value="<?= $e($filters['q']) ?>">
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="pickup_location">Lieu de retrait</label>
                <input class="form-control" id="pickup_location" name="pickup_location" type="text" maxlength="250"
                       data-debounce value="<?= $e($filters['pickup_location']) ?>">
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="pickup_date">Date de départ</label>
                <input class="form-control" id="pickup_date" name="pickup_date" type="date"
                       value="<?= $e($filters['pickup_date']) ?>">
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="return_date">Date de retour</label>
                <input class="form-control" id="return_date" name="return_date" type="date"
                       value="<?= $e($filters['return_date']) ?>">
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="category">Catégorie</label>
                <select class="form-select" id="category" name="category">
                    <option value="">Toutes</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>"<?= $selected('category', (string) $category['id']) ?>><?= $e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="transmission">Boîte de vitesses</label>
                <select class="form-select" id="transmission" name="transmission">
                    <option value="">Toutes</option>
                    <?php foreach (['manuelle', 'automatique'] as $value): ?>
                        <option value="<?= $value ?>"<?= $selected('transmission', $value) ?>><?= ucfirst($value) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="fuel">Carburant</label>
                <select class="form-select" id="fuel" name="fuel">
                    <option value="">Tous</option>
                    <?php foreach (['essence' => 'Essence', 'diesel' => 'Diesel', 'hybride' => 'Hybride', 'électrique' => 'Électrique'] as $value => $label): ?>
                        <option value="<?= $value ?>"<?= $selected('fuel', $value) ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="seats">Places minimum</label>
                <input class="form-control" id="seats" name="seats" type="number" min="1" max="100" step="1"
                       data-debounce value="<?= $e($filters['seats']) ?>">
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="max_budget">Budget maximum (Ar)</label>
                <input class="form-control" id="max_budget" name="max_budget" type="text" inputmode="numeric" maxlength="9"
                       data-debounce value="<?= $e($filters['max_budget']) ?>" aria-describedby="max_budget_help">
                <div class="form-text" id="max_budget_help">Par jour, ou pour tout le séjour si les dates sont remplies.</div>
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <label class="form-label" for="sort">Trier par</label>
                <select class="form-select" id="sort" name="sort">
                    <?php foreach (['price_asc' => 'Prix croissant', 'price_desc' => 'Prix décroissant', 'newest' => 'Plus récent', 'name' => 'Nom'] as $value => $label): ?>
                        <option value="<?= $value ?>"<?= $selected('sort', $value) ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-6 col-lg-3 d-flex align-items-center">
                <div class="form-check">
                    <input class="form-check-input" id="available_only" name="available_only" type="checkbox" value="1"<?= $filters['available_only'] ? ' checked' : '' ?>>
                    <label class="form-check-label" for="available_only">Disponibles seulement</label>
                </div>
            </div>
            <div class="col-12 col-lg-3 d-flex flex-column flex-sm-row align-items-stretch align-items-lg-end gap-2">
                <button class="btn btn-primary" type="submit" data-loading="Recherche en cours…"><?= \Vroum\Support\View::escape(t('catalog.search')) ?></button>
                <a class="btn btn-secondary" href="/accueil">Réinitialiser</a>
            </div>
        </div>
    </form>
<?php endif; ?>

<div id="catalog-results" aria-live="polite">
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
    <?php
    // $queryParams ne contient que les critères réellement saisis (plus le tri et la page).
    $catalogHasFilters = array_diff(array_keys($queryParams), ['sort', 'page']) !== [];
    ?>
    <div class="alert alert-secondary" role="status">
        <?php if ($catalogHasFilters): ?>
            <strong>Aucune voiture ne correspond.</strong>
            Modifiez vos critères. <a href="<?= $catalogPath ?>">Réinitialiser la recherche</a>
        <?php else: ?>
            <strong>Aucune voiture n’est proposée pour le moment.</strong>
            Revenez bientôt : le catalogue sera mis à jour.
        <?php endif; ?>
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
                                <?= \Vroum\Support\Money::format((int) $product['estimated_total_ariary']) ?>
                                <span class="fs-6 fw-normal">total estimé</span>
                            <?php else: ?>
                                <?= \Vroum\Support\Money::format((int) $product['price_per_day']) ?> / jour
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="card-footer">
                        <?php if (($canManageAvailability ?? false) && empty($product['is_available'])): ?>
                            <form class="mb-2" method="post"
                                  action="/voitures/<?= (int) $product['id'] ?>/disponibilite">
                                <input type="hidden" name="_csrf"
                                       value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                <input type="hidden" name="return" value="home">
                                <input type="hidden" name="availability" value="available">
                                <button class="btn btn-sm btn-secondary" type="submit" data-loading="Mise à jour en cours…">
                                    Rendre disponible
                                </button>
                            </form>
                        <?php endif; ?>
                        <?php
                        $detailParams = $queryParams;
                        $detailParams['_catalog'] = !empty($isHome) ? 'home' : 'public';
                        ?>
                        <a class="btn btn-secondary"
                           href="/voitures/<?= (int) $product['id'] ?>?<?= \Vroum\Support\View::escape(http_build_query($detailParams)) ?>">
                            <?= \Vroum\Support\View::escape(t(!empty($canReserve) ? 'catalog.view_book' : 'catalog.view')) ?>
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
</div>
