<?php
/** @var \Vroum\Support\Period $period */
$summary = $dashboard['summary'];
$maxRevenue = 0;
foreach ($dashboard['daily'] as $day) {
    $maxRevenue = max($maxRevenue, (int) $day['revenue_ariary']);
}
$hasRevenue = $maxRevenue > 0;
$ariary = static fn (int $amount): string => \Vroum\Support\Money::format($amount);
$dateFr = static fn (string $iso): string => (new DateTimeImmutable($iso))->format('d/m/Y');
$periodRange = $period->from === $period->to
    ? $dateFr($period->from)
    : $dateFr($period->from) . ' - ' . $dateFr($period->to);
// Chaque chiffre renvoie vers la liste des réservations avec les mêmes filtres.
$links = [
    'today' => '/commandes?' . http_build_query(['periode' => 'jour', 'exclure_annulees' => '1']),
    'revenue' => '/commandes?' . http_build_query(['periode' => $period->key, 'exclure_annulees' => '1']),
    'pending' => '/commandes?' . http_build_query(['periode' => $period->key, 'status' => 'en_attente']),
];
?>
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
<?php
$alerts = $dashboard['alerts'] ?? null;
if ($alerts !== null):
    $lowStock = $alerts['low_stock'];
    $lateCount = (int) $alerts['late_orders']['count'];
    $hasAlert = $lowStock['categories'] !== [] || $lateCount > 0;
    $carWord = static fn (int $n): string => $n . ($n > 1 ? ' voitures disponibles' : ' voiture disponible');
?>
<section class="mb-4" aria-labelledby="alerts-title" data-alerts>
    <h2 class="h5" id="alerts-title">Alertes</h2>
    <?php if (!$hasAlert): ?>
        <p class="alert alert-secondary d-flex gap-2 mb-0" role="status" data-alert="none">
            <svg class="flex-shrink-0 mt-1" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.8 2.8L16 9.5"/></svg>
            <span><strong>Aucune alerte.</strong> Le stock est suffisant et aucune voiture n’est en retard.</span>
        </p>
    <?php endif; ?>
    <?php foreach ($lowStock['categories'] as $category): ?>
        <?php $stockHref = '/produits?' . http_build_query(['status' => 'disponible', 'category' => $category['category_id']]); ?>
        <a class="alert alert-warning d-flex gap-2 text-decoration-none mb-2" href="<?= \Vroum\Support\View::escape($stockHref) ?>"
           data-alert="low_stock" data-category="<?= (int) $category['category_id'] ?>" data-count="<?= (int) $category['available_count'] ?>">
            <svg class="flex-shrink-0 mt-1" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 3 2 21h20L12 3Z"/><path d="M12 10v5"/><path d="M12 18.5v.01"/></svg>
            <span>
                <strong>Stock bas : <?= \Vroum\Support\View::escape($category['category_name']) ?></strong><br>
                <?= \Vroum\Support\View::escape($carWord((int) $category['available_count'])) ?>
                (seuil : moins de <?= (int) $lowStock['threshold'] ?>).
                <span class="text-decoration-underline">Voir les voitures disponibles</span>
            </span>
        </a>
    <?php endforeach; ?>
    <?php if ($lateCount > 0): ?>
        <a class="alert alert-danger d-flex gap-2 text-decoration-none mb-2" href="/commandes?retard=1"
           data-alert="late_orders" data-count="<?= $lateCount ?>">
            <svg class="flex-shrink-0 mt-1" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
            <span>
                <strong>Retard : <?= $lateCount ?> <?= $lateCount > 1 ? 'réservations' : 'réservation' ?> en retard</strong><br>
                La date de retour est dépassée et la voiture n’est pas rendue.
                <span class="text-decoration-underline">Voir les réservations en retard</span>
            </span>
        </a>
    <?php endif; ?>
</section>
<?php endif; ?>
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
                <p class="fs-3 mb-0" data-value="<?= (int) $summary['revenue_ariary'] ?>"><?= $ariary((int) $summary['revenue_ariary']) ?></p>
            </div>
        </a>
    </div>
    <div class="col-md-4">
        <a class="card shadow-sm h-100 text-decoration-none text-reset" href="<?= \Vroum\Support\View::escape($links['pending']) ?>"
           data-metric="pending">
            <div class="card-body">
                <p class="text-muted mb-1">En attente</p>
                <p class="fs-3 mb-0" data-value="<?= (int) $summary['pending_count'] ?>"><?= (int) $summary['pending_count'] ?></p>
            </div>
        </a>
    </div>
</div>
<section class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5">Chiffre d’affaires par jour · <?= \Vroum\Support\View::escape($period->label()) ?></h2>
        <?php if (!$hasRevenue): ?>
            <p class="text-muted mb-0">Aucun chiffre d’affaires sur cette période.</p>
        <?php else: ?>
            <?php foreach ($dashboard['daily'] as $day): ?>
                <?php $width = (int) round((int) $day['revenue_ariary'] * 100 / $maxRevenue); ?>
                <div class="d-flex align-items-center gap-3 mb-2 chart-row">
                    <time class="text-nowrap" datetime="<?= \Vroum\Support\View::escape($day['day']) ?>">
                        <?= \Vroum\Support\View::escape($dateFr($day['day'])) ?>
                    </time>
                    <div class="progress flex-grow-1" role="img"
                         aria-label="Chiffre d’affaires <?= \Vroum\Support\View::escape($ariary((int) $day['revenue_ariary'])) ?>">
                        <div class="progress-bar" style="width: <?= $width ?>%"></div>
                    </div>
                    <span class="text-nowrap"><?= \Vroum\Support\View::escape($ariary((int) $day['revenue_ariary'])) ?></span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
