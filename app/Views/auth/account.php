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
                <input class="form-control" id="display_name" name="display_name" type="text"
                       maxlength="100" autocomplete="name" required
                       value="<?= \Vroum\Support\View::escape($displayName) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="locale">Langue préférée</label>
                <select class="form-select" id="locale" name="locale" required>
                    <option value="fr" <?= $selectedLocale === 'fr' ? 'selected' : '' ?>>Français</option>
                    <option value="en" <?= $selectedLocale === 'en' ? 'selected' : '' ?>>English</option>
                </select>
                <div class="form-text">Cette préférence est enregistrée sur votre compte et conservée après déconnexion.</div>
            </div>
            <button class="btn btn-primary" type="submit" data-loading="Enregistrement du profil en cours…">Enregistrer le profil</button>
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
                <input class="form-control" id="email" name="email" type="email"
                       maxlength="254" autocomplete="email" required
                       value="<?= \Vroum\Support\View::escape($emailInput) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="email_current_password">Mot de passe actuel</label>
                <input class="form-control" id="email_current_password" name="current_password"
                       type="password" autocomplete="current-password" required>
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
