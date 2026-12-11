<?php
$formValues = is_array($formValues ?? null) ? $formValues : [];
$displayName = is_string($formValues['display_name'] ?? null)
    ? $formValues['display_name']
    : $user['display_name'];
$selectedLocale = is_string($formValues['locale'] ?? null)
    && in_array($formValues['locale'], ['fr', 'en'], true)
    ? $formValues['locale']
    : $user['locale'];
$emailInput = is_string($formValues['email'] ?? null) ? $formValues['email'] : '';
$fieldErrors = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$fieldError = static fn (string $name): ?string => is_string($fieldErrors[$name] ?? null) ? $fieldErrors[$name] : null;
?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4">Mon profil</h1>
        <?php if (isset($error)): ?>
            <?php
            $feedback = ['state' => 'error', 'message' => $error, 'dismissible' => true];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php endif; ?>

        <form method="post" action="/profil" class="mb-5">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <h2 class="h5">Informations personnelles</h2>
            <div class="mb-3">
                <label class="form-label" for="display_name">Nom affiché</label>
                <input class="form-control<?= $fieldError('display_name') !== null ? ' is-invalid' : '' ?>" id="display_name" name="display_name" type="text"
                       maxlength="100" autocomplete="name" required
                       <?= $fieldError('display_name') !== null ? 'aria-invalid="true" aria-describedby="display_name_error"' : '' ?>
                       value="<?= \Vroum\Support\View::escape($displayName) ?>">
                <?php if ($fieldError('display_name') !== null): ?><div class="invalid-feedback d-block" id="display_name_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('display_name')) ?></div><?php endif; ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="locale">Langue préférée</label>
                <select class="form-select<?= $fieldError('locale') !== null ? ' is-invalid' : '' ?>" id="locale" name="locale" required <?= $fieldError('locale') !== null ? 'aria-invalid="true" aria-describedby="locale_error"' : '' ?>>
                    <option value="fr" <?= $selectedLocale === 'fr' ? 'selected' : '' ?>>Français</option>
                    <option value="en" <?= $selectedLocale === 'en' ? 'selected' : '' ?>>English</option>
                </select>
                <?php if ($fieldError('locale') !== null): ?><div class="invalid-feedback d-block" id="locale_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('locale')) ?></div><?php endif; ?>
                <div class="form-text">Cette préférence est enregistrée sur votre compte et conservée après déconnexion.</div>
            </div>
            <div class="form-check mb-3">
                <input type="hidden" name="notifications_enabled" value="0">
                <input class="form-check-input" type="checkbox" id="notifications_enabled" name="notifications_enabled" value="1" <?= (int) ($formValues['notifications_enabled'] ?? $user['notifications_enabled'] ?? 1) === 1 ? 'checked' : '' ?>>
                <label class="form-check-label" for="notifications_enabled">Recevoir les notifications par e-mail (hors sécurité)</label>
            </div>
            <button class="btn btn-primary" type="submit" data-loading="Enregistrement du profil en cours…"><?= \Vroum\Support\View::escape(t('profile.save')) ?></button>
        </form>

        <hr>
        <form method="post" action="/profil/email" class="my-4">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <h2 class="h5">Adresse e-mail</h2>
            <p>Adresse actuelle : <strong><?= \Vroum\Support\View::escape($user['email']) ?></strong></p>
            <?php if (is_string($user['pending_email'] ?? null)): ?>
                <p class="text-warning-emphasis">
                    Confirmation en attente pour <?= \Vroum\Support\View::escape($user['pending_email']) ?>.
                    Vous pouvez demander un nouveau lien en ressaisissant l’adresse.
                </p>
            <?php endif; ?>
            <div class="mb-3">
                <label class="form-label" for="email">Nouvelle adresse e-mail</label>
                <input class="form-control<?= $fieldError('email') !== null ? ' is-invalid' : '' ?>" id="email" name="email" type="email"
                       maxlength="254" autocomplete="email" required
                       <?= $fieldError('email') !== null ? 'aria-invalid="true" aria-describedby="email_error"' : '' ?>
                       value="<?= \Vroum\Support\View::escape($emailInput) ?>">
                <?php if ($fieldError('email') !== null): ?><div class="invalid-feedback d-block" id="email_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('email')) ?></div><?php endif; ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="email_current_password">Mot de passe actuel</label>
                <input class="form-control<?= $fieldError('current_password') !== null ? ' is-invalid' : '' ?>" id="email_current_password" name="current_password"
                       type="password" autocomplete="current-password" required <?= $fieldError('current_password') !== null ? 'aria-invalid="true" aria-describedby="email_current_password_error"' : '' ?>>
                <?php if ($fieldError('current_password') !== null): ?><div class="invalid-feedback d-block" id="email_current_password_error" role="alert"><?= \Vroum\Support\View::escape($fieldError('current_password')) ?></div><?php endif; ?>
            </div>
            <button class="btn btn-secondary" type="submit" data-loading="Envoi du lien en cours…">Envoyer un lien de confirmation</button>
        </form>

        <hr>
        <dl class="row mt-4">
            <dt class="col-sm-4">Rôle</dt>
            <dd class="col-sm-8"><?= \Vroum\Support\View::escape($user['role']) ?></dd>
        </dl>
        <p><a href="/profil/mot-de-passe">Changer mon mot de passe</a> <span class="text-muted">(le mot de passe actuel est requis)</span></p>
        <?php if ($user['role'] === 'administrateur'): ?>
            <p><a href="/admin/utilisateurs">Gérer les comptes</a></p>
        <?php endif; ?>
        <form method="post" action="/logout">
            <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
            <button class="btn btn-secondary" type="submit" data-loading="Déconnexion en cours…">Se déconnecter</button>
        </form>
    </div>
</section>
