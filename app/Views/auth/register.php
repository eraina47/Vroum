<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4">Créer un compte</h1>
        <?php if (isset($error)): ?>
            <?php
            $feedback = ['state' => 'error', 'message' => $error, 'dismissible' => true];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php endif; ?>
        <form method="post" action="/register">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <div class="mb-3">
                <label class="form-label" for="display_name">Nom affiché</label>
                <input class="form-control" id="display_name" name="display_name" maxlength="100"
                       autocomplete="name" required
                       value="<?= \Vroum\Support\View::escape($displayName ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Adresse e-mail</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="254"
                       autocomplete="email" required
                       value="<?= \Vroum\Support\View::escape($email ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Mot de passe</label>
                <input class="form-control" id="password" name="password" type="password"
                       minlength="12" maxlength="128" autocomplete="new-password" required>
                <div class="form-text">Au moins 12 caractères.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password_confirmation">Confirmer le mot de passe</label>
                <input class="form-control" id="password_confirmation" name="password_confirmation"
                       type="password" minlength="12" maxlength="128"
                       autocomplete="new-password" required>
            </div>
            <button class="btn btn-primary w-100" type="submit" data-loading="Création du compte en cours…">Créer mon compte</button>
        </form>
        <p class="mt-3 mb-0 text-center">
            Déjà inscrit ? <a href="/login">Se connecter</a>
        </p>
    </div>
</section>
