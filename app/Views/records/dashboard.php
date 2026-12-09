<?php
/** @var \Vroum\Support\Period $period */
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
$hasRevenue = $maxRevenue > 0;
$euros = static fn (int $cents): string => number_format($cents / 100, 2, ',', ' ') . ' €';
$dateFr = static fn (string $iso): string => (new DateTimeImmutable($iso))->format('d/m/Y');
$periodRange = $period->from === $period->to
    ? $dateFr($period->from)
    : $dateFr($period->from) . ' → ' . $dateFr($period->to);
// Chaque chiffre renvoie vers la liste des réservations avec les mêmes filtres.
$links = [
    'today' => '/commandes?' . http_build_query(['periode' => 'jour', 'exclure_annulees' => '1']),
    'revenue' => '/commandes?' . http_build_query(['periode' => $period->key, 'exclure_annulees' => '1']),
    'pending' => '/commandes?' . http_build_query(['periode' => $period->key, 'status' => 'en_attente']),
];
?>
<<<<<<< HEAD
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h1 class="h2 mb-0">Tableau de bord</h1>
    <ul class="nav nav-pills" aria-label="Choix de la période">
        <?php foreach (\Vroum\Support\Period::dashboardOptions() as $key => $label): ?>
            <li class="nav-item">
                <a class="nav-link <?= $key === $period->key ? 'active' : '' ?>"
                   href="/dashboard?periode=<?= \Vroum\Support\View::escape($key) ?>"
                   <?= $key === $period->key ? 'aria-current="page"' : '' ?>><?= \Vroum\Support\View::escape($label) ?></a>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
<p class="text-muted mb-4" data-period="<?= \Vroum\Support\View::escape($period->key) ?>">
    Période : <strong><?= \Vroum\Support\View::escape($period->label()) ?></strong>
    (<?= \Vroum\Support\View::escape($periodRange) ?>)
</p>
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <a class="card shadow-sm h-100 text-decoration-none text-reset" href="<?= \Vroum\Support\View::escape($links['today']) ?>"
           data-metric="today">
            <div class="card-body">
                <p class="text-muted mb-1">Réservations du jour</p>
                <p class="fs-3 mb-0" data-value="<?= (int) $summary['today_count'] ?>"><?= (int) $summary['today_count'] ?></p>
            </div>
        </a>
    </div>
    <div class="col-md-4">
        <a class="card shadow-sm h-100 text-decoration-none text-reset" href="<?= \Vroum\Support\View::escape($links['revenue']) ?>"
           data-metric="revenue">
            <div class="card-body">
                <p class="text-muted mb-1">Chiffre d’affaires</p>
                <p class="fs-3 mb-0" data-value="<?= (int) $summary['revenue_cents'] ?>"><?= $euros((int) $summary['revenue_cents']) ?></p>
            </div>
        </a>
    </div>
    <div class="col-md-4">
        <a class="card shadow-sm h-100 text-decoration-none text-reset" href="<?= \Vroum\Support\View::escape($links['pending']) ?>"
           data-metric="pending">
            <div class="card-body">
                <p class="text-muted mb-1">En attente</p>
                <p class="fs-3 mb-0" data-value="<?= (int) $summary['pending_count'] ?>"><?= (int) $summary['pending_count'] ?></p>
=======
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
>>>>>>> 6585b8a783a51169fc6947716e6d00ff19d397bb
            </div>
        </a>
    </div>
</div>
<section class="card shadow-sm">
    <div class="card-body">
<<<<<<< HEAD
        <h2 class="h5">Chiffre d’affaires par jour · <?= \Vroum\Support\View::escape($period->label()) ?></h2>
        <?php if (!$hasRevenue): ?>
            <p class="text-muted mb-0">Aucun chiffre d’affaires sur cette période.</p>
=======
        <h2 class="h5">Chiffre d’affaires quotidien · <?= \Vroum\Support\View::escape($period['label']) ?></h2>
        <?php if ($dashboard['daily'] === []): ?>
            <p class="text-muted mb-0">Aucune réservation non annulée sur cette période.</p>
>>>>>>> 6585b8a783a51169fc6947716e6d00ff19d397bb
        <?php else: ?>
            <?php foreach ($dashboard['daily'] as $day): ?>
                <?php $width = (int) round((int) $day['revenue_cents'] * 100 / $maxRevenue); ?>
                <div class="d-flex align-items-center gap-3 mb-2">
                    <time class="text-nowrap" datetime="<?= \Vroum\Support\View::escape($day['day']) ?>">
                        <?= \Vroum\Support\View::escape($dateFr($day['day'])) ?>
                    </time>
                    <div class="progress flex-grow-1" role="img"
                         aria-label="Chiffre d’affaires <?= \Vroum\Support\View::escape($euros((int) $day['revenue_cents'])) ?>">
                        <div class="progress-bar" style="width: <?= $width ?>%"></div>
                    </div>
                    <span class="text-nowrap"><?= \Vroum\Support\View::escape($euros((int) $day['revenue_cents'])) ?></span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
