<?php $homeHref = is_array($currentUser ?? null) ? '/accueil' : '/catalogue'; ?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3">Page introuvable</h1>
        <p>La page demandée n’existe pas ou n’est plus disponible.</p>
        <a class="btn btn-primary" href="<?= $homeHref ?>">Retour à l’accueil</a>
    </div>
</section>
