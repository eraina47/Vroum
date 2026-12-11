<div class="row g-4">
    <div class="col-lg-7">
        <img class="img-fluid w-100 rounded shadow-sm"
             src="<?= \Vroum\Support\View::escape(\Vroum\Support\View::vehicleImagePath(
                 (int) $vehicle['id'],
                 $vehicle['image_path'] ?? null
             )) ?>"
             alt="<?= \Vroum\Support\View::escape($vehicle['brand'] . ' ' . $vehicle['model']) ?>"
             style="height: min(65vh, 560px); object-fit: cover;">
    </div>
    <div class="col-lg-5">
        <p class="text-muted mb-1"><?= \Vroum\Support\View::escape($vehicle['category_name']) ?></p>
        <h1 class="h2"><?= \Vroum\Support\View::escape($vehicle['brand'] . ' ' . $vehicle['model']) ?></h1>
        <?php if (!empty($vehicle['description'])): ?>
            <p><?= nl2br(\Vroum\Support\View::escape($vehicle['description'])) ?></p>
        <?php endif; ?>

        <dl class="row">
            <dt class="col-6">Année</dt>
            <dd class="col-6"><?= \Vroum\Support\View::escape($vehicle['year'] ?? '—') ?></dd>
            <dt class="col-6">Places</dt>
            <dd class="col-6"><?= \Vroum\Support\View::escape($vehicle['seats'] ?? '—') ?></dd>
            <dt class="col-6">Boîte de vitesses</dt>
            <dd class="col-6"><?= \Vroum\Support\View::escape(ucfirst($vehicle['transmission'] ?? '—')) ?></dd>
            <dt class="col-6">Carburant</dt>
            <dd class="col-6"><?= \Vroum\Support\View::escape(ucfirst($vehicle['fuel'] ?? '—')) ?></dd>
            <dt class="col-6">Portes</dt>
            <dd class="col-6"><?= \Vroum\Support\View::escape($vehicle['doors'] ?? '—') ?></dd>
            <dt class="col-6">Bagages</dt>
            <dd class="col-6"><?= \Vroum\Support\View::escape($vehicle['luggage'] ?? '—') ?></dd>
            <dt class="col-6">Climatisation</dt>
            <dd class="col-6">
                <?= $vehicle['air_conditioning'] === null
                    ? '—'
                    : ((int) $vehicle['air_conditioning'] === 1 ? 'Oui' : 'Non') ?>
            </dd>
        </dl>

        <div class="card shadow-sm">
            <div class="card-body">
                <p class="fs-4 fw-semibold mb-1">
                    <?= \Vroum\Support\Money::format((int) $vehicle['price_per_day']) ?> / jour
                </p>
                <p class="text-muted">
                    Caution : <?= \Vroum\Support\Money::format((int) $vehicle['deposit_amount']) ?>
                </p>

                <?php if ($canManageAvailability ?? false): ?>
                    <form method="post" action="/voitures/<?= (int) $vehicle['id'] ?>/disponibilite">
                        <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                        <?php if (!$isAvailable): ?>
                            <input type="hidden" name="availability" value="available">
                            <button class="btn btn-primary" type="submit" data-loading="Mise à jour en cours…">Disponible</button>
                            <p class="small text-danger mt-2 mb-0" role="status">
                                <?= \Vroum\Support\View::escape($unavailableReason ?? 'Ce véhicule est indisponible.') ?>
                            </p>
                        <?php else: ?>
                            <input type="hidden" name="availability" value="unavailable">
                            <button class="btn btn-danger" type="submit" data-loading="Mise à jour en cours…">Indisponible</button>
                            <p class="small text-success mt-2 mb-0" role="status">Ce véhicule est disponible.</p>
                        <?php endif; ?>
                    </form>
                <?php elseif (!$isAvailable): ?>
                    <button class="btn btn-primary" type="button" disabled><?= \Vroum\Support\View::escape(t('catalog.book')) ?></button>
                    <p class="small text-danger mt-2 mb-0" role="status">
                        <?= \Vroum\Support\View::escape($unavailableReason ?? 'Ce véhicule est indisponible.') ?>
                    </p>
                <?php elseif ($canReserve): ?>
                    <a class="btn btn-primary"
                       href="<?= \Vroum\Support\View::escape($reservationUrl) ?>"><?= \Vroum\Support\View::escape(t('catalog.book')) ?></a>
                <?php elseif (!$isAuthenticated): ?>
                    <a class="btn btn-primary" href="/login"><?= \Vroum\Support\View::escape(t('catalog.book')) ?></a>
                    <p class="small text-muted mt-2 mb-0">Connectez-vous pour poursuivre la réservation.</p>
                <?php else: ?>
                    <button class="btn btn-primary" type="button" disabled><?= \Vroum\Support\View::escape(t('catalog.book')) ?></button>
                    <p class="small text-muted mt-2 mb-0">
                        Votre compte ne permet pas de réserver ce véhicule.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<section class="mt-5" aria-labelledby="rental-options-title">
    <h2 class="h4" id="rental-options-title">Options de location</h2>
    <?php if ($rentalOptions === []): ?>
        <p class="text-muted">Aucune option supplémentaire n’est proposée.</p>
    <?php else: ?>
        <ul class="list-inline">
            <?php foreach ($rentalOptions as $option): ?>
                <li class="list-inline-item">
                    <span class="badge text-bg-light border">
                        <?= \Vroum\Support\View::escape($option['name']) ?> —
                        <?= \Vroum\Support\Money::format((int) $option['price_ariary']) ?><?= $option['billing_mode'] === 'per_day' ? ' / jour' : ' forfaitaire' ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="mt-4" aria-labelledby="booking-periods-title">
    <h2 class="h4" id="booking-periods-title">Périodes déjà réservées</h2>
    <?php if ($bookingPeriods === []): ?>
        <p class="text-muted">Aucune réservation à venir.</p>
    <?php else: ?>
        <ul class="mb-0">
            <?php foreach ($bookingPeriods as $period): ?>
                <li>Du <?= \Vroum\Support\View::escape($period['pickup_date']) ?>
                    au <?= \Vroum\Support\View::escape($period['return_date']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="mt-5" aria-labelledby="similar-vehicles-title">
    <h2 class="h4 mb-3" id="similar-vehicles-title">Voitures similaires</h2>
    <?php if ($similarVehicles === []): ?>
        <p class="text-muted">Aucune autre voiture de cette catégorie pour le moment.</p>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($similarVehicles as $similarVehicle): ?>
                <div class="col-sm-6 col-lg-4">
                    <a class="card h-100 text-decoration-none text-reset"
                       href="/voitures/<?= (int) $similarVehicle['id'] ?>">
                        <img class="card-img-top"
                             src="<?= \Vroum\Support\View::escape(\Vroum\Support\View::vehicleImagePath(
                                 (int) $similarVehicle['id'],
                                 $similarVehicle['image_path'] ?? null
                             )) ?>"
                             alt="<?= \Vroum\Support\View::escape($similarVehicle['brand'] . ' ' . $similarVehicle['model']) ?>"
                             style="height: 180px; object-fit: cover;" loading="lazy">
                        <div class="card-body">
                            <h3 class="h6">
                                <?= \Vroum\Support\View::escape($similarVehicle['brand'] . ' ' . $similarVehicle['model']) ?>
                            </h3>
                            <p class="mb-0">
                                <?= \Vroum\Support\Money::format((int) $similarVehicle['price_per_day']) ?> / jour
                            </p>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
