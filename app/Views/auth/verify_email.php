<section class="card shadow-sm"><div class="card-body p-4">
    <h1 class="h3">Vérifier l’adresse e-mail</h1>
    <?php if (($state ?? '') === 'valid'): ?>
        <p>Confirmez la vérification de votre adresse e-mail.</p>
        <form method="post" action="/verifier-email/<?= \Vroum\Support\View::escape($token) ?>">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <button class="btn btn-primary" type="submit" data-loading="Vérification en cours…">Vérifier mon adresse</button>
        </form>
    <?php elseif (($state ?? '') === 'verified'): ?>
        <p class="alert alert-success">Votre adresse e-mail est vérifiée. Vous pouvez vous connecter et réserver.</p>
        <a class="btn btn-primary" href="/login">Se connecter</a>
    <?php else: ?>
        <p class="alert alert-danger"><?= ($state ?? '') === 'expired_token' ? 'Ce lien a expiré. Demandez un nouveau lien.' : 'Ce lien est invalide ou a déjà été utilisé.' ?></p>
        <a href="/login">Retour à la connexion</a>
    <?php endif; ?>
</div></section>
