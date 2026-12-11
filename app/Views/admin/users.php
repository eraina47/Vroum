<?php
$roleErrorId = null;
$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
if (isset($error) && preg_match('#^/admin/utilisateurs/(\d+)/role$#', $requestPath, $match) === 1) {
    $roleErrorId = (int) $match[1];
}
$submittedRole = is_string($_POST['role'] ?? null) ? $_POST['role'] : null;
?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4">Gestion des comptes</h1>
        <?php if (isset($error)): ?>
            <?php
            $feedback = ['state' => 'error', 'message' => $error, 'dismissible' => true];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php endif; ?>
        <p><a href="/profil">Retour au compte</a></p>
        <?php if ($users === []): ?>
            <?php
            $feedback = ['state' => 'empty', 'message' => 'Aucun compte pour le moment. Les comptes apparaîtront ici après les inscriptions.'];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                <tr>
                    <th>Compte</th>
                    <th>Rôle</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $account): ?>
                    <tr>
                        <td>
                            <strong><?= \Vroum\Support\View::escape($account['display_name']) ?></strong><br>
                            <span><?= \Vroum\Support\View::escape($account['email']) ?></span>
                            <?php if ((int) $account['is_active'] !== 1): ?>
                                <span class="badge text-bg-secondary">Désactivé</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="post" action="/admin/utilisateurs/<?= (int) $account['id'] ?>/role">
                                <input type="hidden" name="_csrf"
                                       value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                <label class="visually-hidden" for="role-<?= (int) $account['id'] ?>">
                                    Rôle de <?= \Vroum\Support\View::escape($account['display_name']) ?>
                                </label>
                                <?php $roleValue = (int) $account['id'] === $roleErrorId && $submittedRole !== null ? $submittedRole : $account['role']; ?>
                                <select class="form-select<?= (int) $account['id'] === $roleErrorId ? ' is-invalid' : '' ?>" id="role-<?= (int) $account['id'] ?>" name="role"
                                        <?= (int) $account['id'] === $roleErrorId ? 'aria-invalid="true" aria-describedby="role_error_' . (int) $account['id'] . '"' : '' ?>>
                                    <?php if (!in_array($roleValue, $roles, true)): ?>
                                        <option value="<?= \Vroum\Support\View::escape($roleValue) ?>" selected><?= \Vroum\Support\View::escape($roleValue) ?> (invalide)</option>
                                    <?php endif; ?>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?= \Vroum\Support\View::escape($role) ?>"
                                            <?= $roleValue === $role ? 'selected' : '' ?>>
                                            <?= \Vroum\Support\View::escape($role) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ((int) $account['id'] === $roleErrorId): ?><div class="invalid-feedback d-block" id="role_error_<?= (int) $account['id'] ?>" role="alert"><?= \Vroum\Support\View::escape($error) ?></div><?php endif; ?>
                                <button class="btn btn-sm btn-secondary mt-2" type="submit" data-loading="Modification du rôle en cours…">Modifier le rôle</button>
                            </form>
                        </td>
                        <td>
                            <?php if ((int) $account['id'] !== (int) $user['id']): ?>
                                <form method="post"
                                      action="/admin/utilisateurs/<?= (int) $account['id'] ?>/reset-password">
                                    <input type="hidden" name="_csrf"
                                           value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                    <button class="btn btn-sm btn-danger" type="submit" data-loading="Réinitialisation en cours…">
                                        Réinitialiser le mot de passe
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted">Utilisez « Changer mon mot de passe » pour votre compte.</span>
                            <?php endif; ?>
                            <?php if ((int) $account['must_change_password'] === 1): ?>
                                <div class="small text-warning mt-1">Changement requis à la prochaine connexion</div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</section>
