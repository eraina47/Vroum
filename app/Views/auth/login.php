<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4">Connexion</h1>
        <?php if (isset($error)): ?>
            <?php
            $feedback = ['state' => 'error', 'message' => $error, 'dismissible' => true];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php endif; ?>
        <form method="post" action="/login">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <div class="mb-3">
                <label class="form-label" for="email">Adresse e-mail</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="254"
                       autocomplete="username" required
                       value="<?= \Vroum\Support\View::escape($email ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Mot de passe</label>
                <input class="form-control" id="password" name="password" type="password"
                       autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary w-100" type="submit">Se connecter</button>
        </form>
        <p class="mt-3 mb-0 text-center">
            <a href="/forgot-password">Mot de passe oublié ?</a>
        </p>
        <p class="mt-3 mb-0 text-center">
            Pas encore de compte ? <a href="/register">Créer un compte</a>
        </p>
        <a class="btn btn-outline-secondary w-100 mt-3" href="/visiter">Visiter le site en lecture seule</a>
    </div>
</section>
