<?php
$summary = $dashboard['summary'];
$period = $dashboard['period'];
$today = (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-d');
$todayUrl = '/commandes?' . http_build_query(['from' => $today, 'to' => $today]);
$revenueUrl = '/commandes?' . http_build_query([
    'from' => $period['from'],
    'to' => $period['to'],
    'exclude_cancelled' => '1',
]);
$pendingUrl = '/commandes?' . http_build_query([
    'from' => $period['from'],
    'to' => $period['to'],
    'status' => 'en_attente',
]);
$maxRevenue = 0;
foreach ($dashboard['daily'] as $day) {
    $maxRevenue = max($maxRevenue, (int) $day['revenue_cents']);
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <h1 class="h2 mb-1">Tableau de bord</h1>
        <p class="text-muted mb-0">
            Période : <?= \Vroum\Support\View::escape($period['label']) ?>
            (<?= \Vroum\Support\View::escape($period['from']) ?>
            au <?= \Vroum\Support\View::escape($period['to']) ?>)
        </p>
    </div>
    <form method="get" action="/dashboard">
        <label class="form-label" for="period">Période</label>
        <select class="form-select" id="period" name="period" onchange="this.form.submit()">
            <?php foreach ([
                '7_days' => '7 jours',
                '30_days' => '30 jours',
                'current_month' => 'Mois en cours',
            ] as $value => $label): ?>
                <option value="<?= \Vroum\Support\View::escape($value) ?>"
                    <?= $period['value'] === $value ? 'selected' : '' ?>>
                    <?= \Vroum\Support\View::escape($label) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-4">
        <a class="card shadow-sm h-100 text-decoration-none text-reset" href="<?= \Vroum\Support\View::escape($todayUrl) ?>">
            <div class="card-body">
                <p class="text-muted mb-1">Réservations du jour</p>
                <p class="fs-3 mb-0"><?= (int) $summary['today_count'] ?></p>
                <span class="small text-primary">Voir les réservations du jour</span>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-4">
        <a class="card shadow-sm h-100 text-decoration-none text-reset" href="<?= \Vroum\Support\View::escape($revenueUrl) ?>">
            <div class="card-body">
                <p class="text-muted mb-1">Chiffre d’affaires · <?= \Vroum\Support\View::escape($period['label']) ?></p>
                <p class="fs-3 mb-0"><?= number_format((int) $summary['revenue_cents'] / 100, 2, ',', ' ') ?> €</p>
                <span class="small text-primary">Voir les réservations non annulées</span>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-4">
        <a class="card shadow-sm h-100 text-decoration-none text-reset" href="<?= \Vroum\Support\View::escape($pendingUrl) ?>">
            <div class="card-body">
                <p class="text-muted mb-1">En attente · <?= \Vroum\Support\View::escape($period['label']) ?></p>
                <p class="fs-3 mb-0"><?= (int) $summary['pending_count'] ?></p>
                <span class="small text-primary">Voir les réservations en attente</span>
            </div>
        </a>
    </div>
</div>
<section class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5">Chiffre d’affaires quotidien · <?= \Vroum\Support\View::escape($period['label']) ?></h2>
        <?php if ($dashboard['daily'] === []): ?>
            <p class="text-muted mb-0">Aucune réservation non annulée sur cette période.</p>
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
