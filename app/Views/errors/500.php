<?php $homeHref = is_array($currentUser ?? null) ? '/accueil' : '/catalogue'; ?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3">Une erreur est survenue</h1>
        <p>La requête n’a pas pu être traitée. Réessayez plus tard.</p>
        <a class="btn btn-primary" href="<?= $homeHref ?>">Retour à l’accueil</a>
    </div>
</section>
