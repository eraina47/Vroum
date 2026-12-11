<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-3">Changer le mot de passe</h1>
        <?php if ($forced): ?>
            <div class="alert alert-warning" role="alert">
                Un administrateur a réinitialisé ce compte. Choisissez un nouveau mot de passe pour continuer.
            </div>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <?php
            $feedback = ['state' => 'error', 'message' => $error, 'dismissible' => true];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php endif; ?>
        <form method="post" action="/profil/mot-de-passe">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <div class="mb-3">
                <label class="form-label" for="current_password">Mot de passe actuel</label>
                <input class="form-control" id="current_password" name="current_password"
                       type="password" autocomplete="current-password" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="new_password">Nouveau mot de passe</label>
                <input class="form-control" id="new_password" name="new_password"
                       type="password" minlength="12" maxlength="128"
                       autocomplete="new-password" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password_confirmation">Confirmer le nouveau mot de passe</label>
                <input class="form-control" id="password_confirmation" name="password_confirmation"
                       type="password" minlength="12" maxlength="128"
                       autocomplete="new-password" required>
            </div>
            <button class="btn btn-primary" type="submit" data-loading="Enregistrement du mot de passe en cours…">Enregistrer</button>
            <?php if (!$forced): ?>
                <a class="btn btn-secondary" href="/profil">Annuler</a>
            <?php endif; ?>
        </form>
    </div>
</section>
