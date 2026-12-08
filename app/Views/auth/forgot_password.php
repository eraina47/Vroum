<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4">Mot de passe oublié</h1>
        <?php if (isset($error)): ?>
            <?php
            $feedback = ['state' => 'error', 'message' => $error, 'dismissible' => true];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php endif; ?>
        <p>Indiquez l’adresse e-mail associée à votre compte. Si un compte existe, un lien de réinitialisation sera envoyé.</p>
        <form method="post" action="/forgot-password">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <div class="mb-3">
                <label class="form-label" for="email">Adresse e-mail</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="254"
                       autocomplete="email" required
                       value="<?= \Vroum\Support\View::escape($email ?? '') ?>">
            </div>
            <button class="btn btn-primary w-100" type="submit">Envoyer le lien</button>
        </form>
        <p class="mt-3 mb-0 text-center"><a href="/login">Retour à la connexion</a></p>
    </div>
</section>
