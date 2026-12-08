<section class="card shadow-sm" role="status">
    <div class="card-body p-4">
        <h1 class="h3">Réservation créée</h1>
        <p>Votre demande a bien été enregistrée.</p>
        <p class="mb-4">
            Référence de la réservation :
            <strong><?= \Vroum\Support\View::escape($reference) ?></strong>
        </p>
        <a class="btn btn-primary" href="/commandes/<?= (int) $orderId ?>">Voir la réservation</a>
        <a class="btn btn-outline-secondary" href="/accueil">Retour à l’accueil</a>
    </div>
</section>
