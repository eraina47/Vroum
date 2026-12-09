<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= \Vroum\Support\View::escape($title ?? 'Vroum') ?> · Vroum</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { min-height: 100vh; background: #f5f7fa; }
        main { max-width: 1100px; }
        .navbar-brand { letter-spacing: .04em; font-weight: 700; }
        .card { border: 0; }
    </style>
</head>
<body>
<?php
$isAuthenticated = is_array($currentUser ?? null);
$currentRole = $isAuthenticated ? ($currentUser['role'] ?? null) : null;
$canViewPublicCatalog = !$isAuthenticated || $currentRole === 'visiteur';
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="<?= $isAuthenticated ? '/accueil' : '/catalogue' ?>">Vroum</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Ouvrir la navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <div class="navbar-nav me-auto">
                <?php if ($isAuthenticated): ?>
                    <a class="nav-link" href="/accueil">Accueil</a>
                <?php endif; ?>
                <?php if ($canViewPublicCatalog): ?>
                    <a class="nav-link" href="/catalogue">Catalogue</a>
                <?php endif; ?>
                <?php if (\Vroum\Support\Permissions::allows($currentRole, 'view_dashboard')): ?>
                    <a class="nav-link" href="/dashboard">Tableau de bord</a>
                <?php endif; ?>
                <?php if (\Vroum\Support\Permissions::allows($currentRole, 'products.manage')): ?>
                    <a class="nav-link" href="/produits">Véhicules</a>
                <?php endif; ?>
                <?php if (\Vroum\Support\Permissions::allows($currentRole, 'customers.view')): ?>
                    <a class="nav-link" href="/clients">Clients</a>
                <?php endif; ?>
                <?php if (\Vroum\Support\Permissions::allows($currentRole, 'orders.view')): ?>
                    <a class="nav-link" href="/commandes">
                        <?= \Vroum\Support\Permissions::canAccessAllRecords($currentRole) ? 'Réservations' : 'Mes réservations' ?>
                    </a>
                <?php endif; ?>
                <?php if (\Vroum\Support\Permissions::allows($currentRole, 'view_dashboard')): ?>
                    <a class="nav-link" href="/dashboard">Tableau de bord</a>
                <?php endif; ?>
                <?php if (\Vroum\Support\Permissions::allows($currentRole, 'manage_profile')): ?>
                    <a class="nav-link" href="/profil">Mon profil</a>
                <?php endif; ?>
                <?php if (\Vroum\Support\Permissions::allows($currentRole, 'manage_trash')): ?>
                    <a class="nav-link" href="/corbeille">Corbeille</a>
                <?php endif; ?>
                <?php if (\Vroum\Support\Permissions::allows($currentRole, 'manage_accounts')): ?>
                    <a class="nav-link" href="/admin/password-reset-requests">Demandes de réinitialisation</a>
                    <a class="nav-link" href="/admin/utilisateurs">Comptes utilisateurs</a>
                    <a class="nav-link" href="/admin/journal">Journal d’audit</a>
                <?php endif; ?>
            </div>
            <div class="navbar-nav">
                <?php if ($isAuthenticated): ?>
                    <?php if (\Vroum\Support\Permissions::allows($currentRole, 'manage_profile')): ?>
                        <a class="nav-link" href="/profil">Mon profil</a>
                    <?php endif; ?>
                    <span class="navbar-text me-lg-3">
                        <?= \Vroum\Support\View::escape($currentUser['display_name'] ?? 'Connecté') ?>
                    </span>
                    <form class="d-flex" method="post" action="/logout">
                        <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                        <button class="btn btn-outline-light btn-sm" type="submit">Se déconnecter</button>
                    </form>
                <?php else: ?>
                    <a class="nav-link" href="/login">Connexion</a>
                    <a class="nav-link" href="/register">Créer un compte</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
<main class="container py-4">
    <?php if ($isAuthenticated && empty($currentUser['email_verified_at'])): ?>
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-3" role="status">
            <span>Vérifiez votre adresse e-mail pour pouvoir créer une réservation.</span>
            <form method="post" action="/renvoyer-verification" class="d-flex gap-2">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <input type="hidden" name="email" value="<?= \Vroum\Support\View::escape($currentUser['email']) ?>">
                <button class="btn btn-sm btn-outline-dark" type="submit">Renvoyer</button>
            </form>
        </div>
    <?php endif; ?>
    <?php if (is_array($flash ?? null)): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : \Vroum\Support\View::escape($flash['type']) ?>"
             role="status">
            <?= \Vroum\Support\View::escape($flash['message']) ?>
        </div>
    <?php endif; ?>
    <?= $content ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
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
