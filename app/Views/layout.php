<!doctype html>
<html lang="<?= \Vroum\Support\View::escape($_SESSION['current_user']['locale'] ?? 'fr') ?>" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= \Vroum\Support\View::escape($title ?? 'Vroum') ?> · Vroum</title>
    <script>
        /* Applique le thème enregistré avant l'affichage (évite le flash blanc). */
        try {
            var t = localStorage.getItem('vroumTheme');
            if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-bs-theme', t);
        } catch (e) {}
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/css/vroum.css" rel="stylesheet">
</head>
<body>
<div id="connection-banner" class="alert alert-warning rounded-0 text-center mb-0 d-none" role="status" aria-live="polite"
     data-offline="<?= \Vroum\Support\View::escape(t('network.offline')) ?>" data-online="<?= \Vroum\Support\View::escape(t('network.online')) ?>">
    <span aria-hidden="true">⚠</span> <span data-connection-text></span>
</div>
<a class="skip-link" href="#contenu"><?= \Vroum\Support\View::escape(t('menu.home')) ?></a>
<?php
$isAuthenticated = is_array($currentUser ?? null);
$currentRole = $isAuthenticated ? ($currentUser['role'] ?? null) : null;
$canViewPublicCatalog = !$isAuthenticated || $currentRole === 'visiteur';
$displayName = (string) ($currentUser['display_name'] ?? 'Connecté');
$initial = mb_strtoupper(mb_substr($displayName !== '' ? $displayName : 'C', 0, 1));
$can = static fn (string $permission): bool => \Vroum\Support\Permissions::allows($currentRole, $permission);
?>
<header class="site-header">
    <nav class="navbar navbar-expand-lg site-nav" aria-label="Navigation principale">
        <div class="container-fluid px-0">
            <a class="brand" href="<?= $isAuthenticated ? '/accueil' : '/catalogue' ?>">
                <span class="brand-name">Vroum</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                    aria-controls="mainNav" aria-expanded="false" aria-label="Ouvrir la navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNav">
                <div class="navbar-nav main-links mx-lg-auto">
                    <?php if ($isAuthenticated): ?>
                        <a class="nav-link" href="/accueil"><?= \Vroum\Support\View::escape(t('menu.home')) ?></a>
                    <?php endif; ?>
                    <?php if ($canViewPublicCatalog): ?>
                        <a class="nav-link" href="/catalogue"><?= \Vroum\Support\View::escape(t('menu.catalog')) ?></a>
                    <?php endif; ?>
                    <?php if ($can('view_dashboard')): ?>
                        <a class="nav-link" href="/dashboard"><?= \Vroum\Support\View::escape(t('menu.dashboard')) ?></a>
                    <?php endif; ?>
                    <?php if ($can('products.manage')): ?>
                        <a class="nav-link" href="/produits"><?= \Vroum\Support\View::escape(t('menu.vehicles')) ?></a>
                    <?php endif; ?>
                    <?php if ($can('customers.view')): ?>
                        <a class="nav-link" href="/clients"><?= \Vroum\Support\View::escape(t('menu.customers')) ?></a>
                    <?php endif; ?>
                    <?php if ($can('orders.view')): ?>
                        <a class="nav-link" href="/commandes">
                            <?= \Vroum\Support\View::escape(t(\Vroum\Support\Permissions::canAccessAllRecords($currentRole) ? 'menu.orders' : 'menu.my_orders')) ?>
                        </a>
                    <?php endif; ?>
                </div>
                <div class="nav-actions d-flex align-items-lg-center gap-2">
                    <button class="btn btn-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#settingsPanel"
                            aria-expanded="false" aria-controls="settingsPanel">
                        <?= \Vroum\Support\View::escape(t('menu.settings')) ?>
                    </button>
                    <?php if ($isAuthenticated): ?>
                        <span class="user-chip">
                            <span class="avatar" aria-hidden="true"><?= \Vroum\Support\View::escape($initial) ?></span>
                            <span class="d-none d-xl-inline"><?= \Vroum\Support\View::escape($displayName) ?></span>
                        </span>
                        <form class="d-flex m-0" method="post" action="/logout">
                            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                            <button class="btn btn-secondary" type="submit" data-loading="Déconnexion en cours…">Se déconnecter</button>
                        </form>
                    <?php else: ?>
                        <a class="btn btn-secondary" href="/login">Connexion</a>
                        <a class="btn btn-primary" href="/register">Créer un compte</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>

    <!-- Panneau Paramètres : s'ouvre à l'horizontale sous le menu -->
    <div class="collapse settings-panel" id="settingsPanel">
        <div class="settings-wrap">
            <div class="settings-inner">
                <span class="settings-title">Paramètres</span>
                <?php if ($can('manage_profile')): ?>
                    <a class="nav-link" href="/profil">Mon profil</a>
                <?php endif; ?>
                <?php if ($can('manage_trash')): ?>
                    <a class="nav-link" href="/corbeille">Corbeille</a>
                <?php endif; ?>
                <?php if ($can('manage_accounts')): ?>
                    <a class="nav-link" href="/admin/utilisateurs">Comptes utilisateurs</a>
                    <a class="nav-link" href="/admin/journal">Journal d’audit</a>
                <?php endif; ?>
                <span class="spacer"></span>
                <button class="btn btn-secondary theme-toggle" type="button" id="themeToggle">
                    <span data-theme-label>Mode sombre</span>
                </button>
            </div>
        </div>
    </div>
</header>

<main class="container py-4" id="contenu" tabindex="-1">
    <?php require __DIR__ . '/partials/breadcrumb.php'; ?>
    <?php if (is_array($flash ?? null)): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : \Vroum\Support\View::escape($flash['type']) ?>"
             role="status">
            <?= \Vroum\Support\View::escape($flash['message']) ?>
        </div>
    <?php endif; ?>
    <?= $content ?>
</main>

<footer class="site-footer">
    <strong>Vroum</strong> · Location de voitures
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
<script src="/js/vroum.js"></script>
<script>
    (() => {
        const search = document.querySelector('#q, #catalog_q');
        if (!search) return;

        const savedFocus = sessionStorage.getItem('catalogSearchFocus');
        if (savedFocus === search.id) {
            sessionStorage.removeItem('catalogSearchFocus');
            search.focus();
            search.setSelectionRange(search.value.length, search.value.length);
        }

        let timer;
        search.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                sessionStorage.setItem('catalogSearchFocus', search.id);
                search.form.requestSubmit();
            }, 350);
        });
    })();
</script>
</body>
</html>
