<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4">Mot de passe oublié</h1>
        <?php if (isset($error)): ?>
            <?php
            $feedback = ['state' => 'error', 'message' => $error, 'dismissible' => true];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php endif; ?>
        <p>Indiquez l’adresse e-mail de votre compte, puis choisissez un nouveau mot de passe.</p>
        <form method="post" action="/forgot-password">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <div class="mb-3">
                <label class="form-label" for="email">Adresse e-mail</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="254"
                       autocomplete="email" required
                       value="<?= \Vroum\Support\View::escape($email ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="new_password">Nouveau mot de passe</label>
                <input class="form-control" id="new_password" name="new_password" type="password"
                       minlength="12" maxlength="128" autocomplete="new-password" required>
                <div class="form-text">Au moins 12 caractères.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password_confirmation">Confirmer le nouveau mot de passe</label>
                <input class="form-control" id="password_confirmation" name="password_confirmation"
                       type="password" minlength="12" maxlength="128" autocomplete="new-password" required>
            </div>
            <button class="btn btn-primary w-100" type="submit" data-loading="Enregistrement du mot de passe en cours…">Enregistrer le nouveau mot de passe</button>
        </form>
        <p class="mt-3 mb-0 text-center"><a href="/login">Retour à la connexion</a></p>
    </div>
</section>
