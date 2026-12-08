<?php
$summary = $dashboard['summary'];
$maxRevenue = 0;
foreach ($dashboard['daily'] as $day) {
    $maxRevenue = max($maxRevenue, (int) $day['revenue_cents']);
}
?>
<h1 class="h2 mb-4">Tableau de bord</h1>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3"><div class="card shadow-sm h-100"><div class="card-body">
        <p class="text-muted mb-1">Réservations visibles</p><p class="fs-3 mb-0"><?= (int) $summary['order_count'] ?></p>
    </div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card shadow-sm h-100"><div class="card-body">
        <p class="text-muted mb-1">Réservations du jour</p><p class="fs-3 mb-0"><?= (int) $summary['today_count'] ?></p>
    </div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card shadow-sm h-100"><div class="card-body">
        <p class="text-muted mb-1">En attente</p><p class="fs-3 mb-0"><?= (int) $summary['pending_count'] ?></p>
    </div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card shadow-sm h-100"><div class="card-body">
        <p class="text-muted mb-1">Chiffre d'affaires</p>
        <p class="fs-3 mb-0"><?= number_format((int) $summary['revenue_cents'] / 100, 2, ',', ' ') ?> €</p>
    </div></div></div>
</div>
<section class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5">Chiffre d’affaires sur les sept derniers jours</h2>
        <?php if ($dashboard['daily'] === []): ?>
            <p class="text-muted mb-0">Aucune commande sur cette période.</p>
        <?php else: ?>
            <?php foreach ($dashboard['daily'] as $day): ?>
                <?php $width = $maxRevenue === 0 ? 0 : (int) round((int) $day['revenue_cents'] * 100 / $maxRevenue); ?>
                <div class="d-flex align-items-center gap-3 mb-2">
                    <time class="text-nowrap" datetime="<?= \Vroum\Support\View::escape($day['day']) ?>">
                        <?= \Vroum\Support\View::escape($day['day']) ?>
                    </time>
                    <div class="progress flex-grow-1" role="img"
                         aria-label="Chiffre d’affaires <?= number_format((int) $day['revenue_cents'] / 100, 2, ',', ' ') ?> euros">
                        <div class="progress-bar" style="width: <?= $width ?>%"></div>
                    </div>
                    <span class="text-nowrap"><?= number_format((int) $day['revenue_cents'] / 100, 2, ',', ' ') ?> €</span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
