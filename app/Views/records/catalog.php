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
                    <div class="card-body">
                        <p class="text-muted mb-1"><?= \Vroum\Support\View::escape($product['category_name']) ?></p>
                        <h2 class="h5"><?= \Vroum\Support\View::escape($product['name']) ?></h2>
                        <p><?= \Vroum\Support\View::escape($product['description'] ?? '') ?></p>
                        <p class="fs-5 fw-semibold mb-0">
                            <?= number_format((int) $product['price_cents'] / 100, 2, ',', ' ') ?> €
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
