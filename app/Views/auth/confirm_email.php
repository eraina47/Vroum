<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-3">Confirmer l’adresse e-mail</h1>
        <?php if (!empty($validToken)): ?>
            <p>Confirmez que vous souhaitez utiliser cette nouvelle adresse sur votre compte Vroum.</p>
            <form method="post" action="/profil/email/confirmation">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <input type="hidden" name="token" value="<?= \Vroum\Support\View::escape($token) ?>">
                <button class="btn btn-primary" type="submit" data-loading="Vérification en cours…">Confirmer mon adresse</button>
            </form>
        <?php else: ?>
            <?php if (!isset($confirmed)): ?>
                <?php
                $feedback = [
                    'state' => 'error',
                    'message' => 'Le lien est invalide. Depuis votre profil, demandez un nouveau lien de confirmation.',
                    'dismissible' => false,
                ];
                require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
                ?>
            <?php endif; ?>
            <a class="btn btn-secondary" href="/login"><?= !empty($confirmed) ? 'Se connecter' : 'Retour à la connexion' ?></a>
        <?php endif; ?>
    </div>
</section>
