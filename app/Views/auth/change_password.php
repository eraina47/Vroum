<?php
$fieldErrors = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$fieldError = static fn (string $name): ?string => is_string($fieldErrors[$name] ?? null) ? $fieldErrors[$name] : null;
?>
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
                <input class="form-control<?= $fieldError('current_password') !== null ? ' is-invalid' : '' ?>" id="current_password" name="current_password"
                       type="password" autocomplete="current-password" required <?= $fieldError('current_password') !== null ? 'aria-invalid="true" aria-describedby="current_password_error"' : '' ?>>
                <?php if ($fieldError('current_password') !== null): ?><div class="invalid-feedback d-block" id="current_password_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('current_password')) ?></div><?php endif; ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="new_password">Nouveau mot de passe</label>
                <input class="form-control<?= $fieldError('new_password') !== null ? ' is-invalid' : '' ?>" id="new_password" name="new_password"
                       type="password" minlength="12" maxlength="128"
                       autocomplete="new-password" required <?= $fieldError('new_password') !== null ? 'aria-invalid="true" aria-describedby="new_password_error"' : '' ?>>
                <?php if ($fieldError('new_password') !== null): ?><div class="invalid-feedback d-block" id="new_password_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('new_password')) ?></div><?php endif; ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password_confirmation">Confirmer le nouveau mot de passe</label>
                <input class="form-control<?= $fieldError('password_confirmation') !== null ? ' is-invalid' : '' ?>" id="password_confirmation" name="password_confirmation"
                       type="password" minlength="12" maxlength="128"
                       autocomplete="new-password" required <?= $fieldError('password_confirmation') !== null ? 'aria-invalid="true" aria-describedby="password_confirmation_error"' : '' ?>>
                <?php if ($fieldError('password_confirmation') !== null): ?><div class="invalid-feedback d-block" id="password_confirmation_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('password_confirmation')) ?></div><?php endif; ?>
            </div>
            <button class="btn btn-primary" type="submit" data-loading="Enregistrement du mot de passe en cours…">Enregistrer</button>
            <?php if (!$forced): ?>
                <a class="btn btn-secondary" href="/profil">Annuler</a>
            <?php endif; ?>
        </form>
    </div>
</section>
