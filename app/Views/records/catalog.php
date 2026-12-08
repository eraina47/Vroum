<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h2">Catalogue des produits</h1>
</div>
<?php if ($products === []): ?>
    <div class="alert alert-secondary" role="status">Le catalogue est vide pour le moment.</div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($products as $product): ?>
            <div class="col-md-6 col-lg-4">
                <article class="card shadow-sm h-100">
<<<<<<< HEAD
                    <img class="card-img-top" src="<?= \Vroum\Support\View::escape(\Vroum\Support\View::productImage($product)) ?>"
                         alt="<?= \Vroum\Support\View::escape($product['brand'] . ' ' . $product['model']) ?>"
                         style="height: 220px; object-fit: cover;">
=======
                    <img class="card-img-top"
                         src="<?= \Vroum\Support\View::escape(\Vroum\Support\View::vehicleImagePath((int) $product['id'], $product['image_path'] ?? null)) ?>"
                         alt="<?= \Vroum\Support\View::escape($product['brand'] . ' ' . $product['model']) ?>"
                         loading="lazy">
>>>>>>> 59368cb9a768e0a1fc6fffcf6127551e12ba403c
                    <div class="card-body">
                        <p class="text-muted mb-1"><?= \Vroum\Support\View::escape($product['category_name']) ?></p>
                        <h2 class="h5">
                            <?= \Vroum\Support\View::escape($product['brand']) ?>
                            <?= \Vroum\Support\View::escape($product['model']) ?>
                        </h2>
                        <p><?= \Vroum\Support\View::escape($product['description'] ?? '') ?></p>
                        <?php if ($product['year'] !== null): ?>
                            <p class="mb-1">Année : <?= (int) $product['year'] ?></p>
                        <?php endif; ?>
                        <?php if ($product['seats'] !== null): ?>
                            <p class="mb-1">Places : <?= (int) $product['seats'] ?></p>
                        <?php endif; ?>
                        <p class="fs-5 fw-semibold mb-0">
                            <?= number_format((int) $product['price_per_day'] / 100, 2, ',', ' ') ?> € / jour
                        </p>
                    </div>
                    <div class="card-footer bg-white border-0">
                        <a href="/produits/<?= (int) $product['id'] ?>">Voir le produit</a>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
