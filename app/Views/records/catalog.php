<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h2"><?= \Vroum\Support\View::escape($title ?? 'Catalogue des voitures') ?></h1>
</div>
<?php if ($products === []): ?>
    <div class="alert alert-secondary" role="status">Le catalogue est vide pour le moment.</div>
<?php else: ?>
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
                        <?php if (!empty($product['is_available_today'])): ?>
                            <span class="badge text-bg-success">
                                <span aria-hidden="true">✓</span> Disponible
                            </span>
                        <?php else: ?>
                            <span class="badge text-bg-danger">
                                <span aria-hidden="true">!</span> Indisponible
                            </span>
                            <p class="small text-muted mt-2 mb-0">
                                <?= \Vroum\Support\View::escape($product['availability_detail'] ?? 'Indisponible') ?>
                            </p>
                        <?php endif; ?>
                        <p class="fs-5 fw-semibold mb-0">
                            <?= number_format((int) $product['price_per_day'] / 100, 2, ',', ' ') ?> € / jour
                        </p>
                    </div>
                    <div class="card-footer bg-white border-0">
                        <a class="btn btn-outline-primary"
                           href="/produits/<?= (int) $product['id'] ?>">
                            <?= !empty($canReserve) ? 'Voir / Réserver' : 'Voir' ?>
                        </a>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
