<?php $homeHref = is_array($currentUser ?? null) ? '/accueil' : '/catalogue'; ?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3">Requête non valide</h1>
        <p>La requête a expiré ou n’est pas valide. Rechargez la page puis réessayez. Aucune modification n’a été enregistrée.</p>
        <a class="btn btn-primary" href="<?= $homeHref ?>">Retour à l’accueil</a>
    </div>
</section>
