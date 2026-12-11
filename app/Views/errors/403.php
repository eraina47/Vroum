<?php $homeHref = is_array($currentUser ?? null) ? '/accueil' : '/catalogue'; ?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3">Accès refusé</h1>
        <p>Votre compte n’a pas les droits nécessaires pour consulter cette page.</p>
        <a class="btn btn-primary" href="<?= $homeHref ?>">Retour à l’accueil</a>
    </div>
</section>
