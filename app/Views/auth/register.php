<?php
$fieldErrors = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$fieldError = static fn (string $name): ?string => is_string($fieldErrors[$name] ?? null) ? $fieldErrors[$name] : null;
?>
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
                <input class="form-control<?= $fieldError('display_name') !== null ? ' is-invalid' : '' ?>" id="display_name" name="display_name" maxlength="100"
                       autocomplete="name" required
                       <?= $fieldError('display_name') !== null ? 'aria-invalid="true" aria-describedby="display_name_error"' : '' ?>
                       value="<?= \Vroum\Support\View::escape($displayName ?? '') ?>">
                <?php if ($fieldError('display_name') !== null): ?><div class="invalid-feedback d-block" id="display_name_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('display_name')) ?></div><?php endif; ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Adresse e-mail</label>
                <input class="form-control<?= $fieldError('email') !== null ? ' is-invalid' : '' ?>" id="email" name="email" type="email" maxlength="254"
                       autocomplete="email" required
                       <?= $fieldError('email') !== null ? 'aria-invalid="true" aria-describedby="email_error"' : '' ?>
                       value="<?= \Vroum\Support\View::escape($email ?? '') ?>">
                <?php if ($fieldError('email') !== null): ?><div class="invalid-feedback d-block" id="email_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('email')) ?></div><?php endif; ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Mot de passe</label>
                <input class="form-control<?= $fieldError('password') !== null ? ' is-invalid' : '' ?>" id="password" name="password" type="password"
                       minlength="12" maxlength="128" autocomplete="new-password" required <?= $fieldError('password') !== null ? 'aria-invalid="true" aria-describedby="password_error"' : '' ?>>
                <?php if ($fieldError('password') !== null): ?><div class="invalid-feedback d-block" id="password_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('password')) ?></div><?php endif; ?>
                <div class="form-text">Au moins 12 caractères.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password_confirmation">Confirmer le mot de passe</label>
                <input class="form-control<?= $fieldError('password_confirmation') !== null ? ' is-invalid' : '' ?>" id="password_confirmation" name="password_confirmation"
                       type="password" minlength="12" maxlength="128"
                       autocomplete="new-password" required <?= $fieldError('password_confirmation') !== null ? 'aria-invalid="true" aria-describedby="password_confirmation_error"' : '' ?>>
                <?php if ($fieldError('password_confirmation') !== null): ?><div class="invalid-feedback d-block" id="password_confirmation_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('password_confirmation')) ?></div><?php endif; ?>
            </div>
            <button class="btn btn-primary w-100" type="submit" data-loading="Création du compte en cours…">Créer mon compte</button>
        </form>
        <p class="mt-3 mb-0 text-center">
            Déjà inscrit ? <a href="/login">Se connecter</a>
        </p>
    </div>
</section>
