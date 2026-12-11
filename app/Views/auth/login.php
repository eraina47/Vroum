<?php
$fieldErrors = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$fieldError = static fn (string $name): ?string => is_string($fieldErrors[$name] ?? null) ? $fieldErrors[$name] : null;
?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4"><?= \Vroum\Support\View::escape(t('auth.login')) ?></h1>
        <?php if (isset($error)): ?>
            <?php
            $feedback = ['state' => 'error', 'message' => $error, 'dismissible' => true];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php endif; ?>
        <form method="post" action="/login">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <div class="mb-3">
                <label class="form-label" for="email"><?= \Vroum\Support\View::escape(t('auth.email')) ?></label>
                <input class="form-control<?= $fieldError('email') !== null ? ' is-invalid' : '' ?>" id="email" name="email" type="email" maxlength="254"
                       autocomplete="username" required
                       <?= $fieldError('email') !== null ? 'aria-invalid="true" aria-describedby="email_error"' : '' ?>
                       value="<?= \Vroum\Support\View::escape($email ?? '') ?>">
                <?php if ($fieldError('email') !== null): ?><div class="invalid-feedback d-block" id="email_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('email')) ?></div><?php endif; ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password"><?= \Vroum\Support\View::escape(t('auth.password')) ?></label>
                <input class="form-control<?= $fieldError('password') !== null ? ' is-invalid' : '' ?>" id="password" name="password" type="password"
                       autocomplete="current-password" required <?= $fieldError('password') !== null ? 'aria-invalid="true" aria-describedby="password_error"' : '' ?>>
                <?php if ($fieldError('password') !== null): ?><div class="invalid-feedback d-block" id="password_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('password')) ?></div><?php endif; ?>
            </div>
            <button class="btn btn-primary w-100" type="submit" data-loading="Connexion en cours…"><?= \Vroum\Support\View::escape(t('auth.sign_in')) ?></button>
        </form>
        <p class="mt-3 mb-0 text-center">
            <a href="/forgot-password">Mot de passe oublié ?</a>
        </p>
        <p class="mt-3 mb-0 text-center">
            Pas encore de compte ? <a href="/register">Créer un compte</a>
        </p>
    </div>
</section>
