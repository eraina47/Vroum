<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4">Demandes de réinitialisation</h1>
        <?php if (isset($error)): ?>
            <?php
            $feedback = ['state' => 'error', 'message' => $error, 'dismissible' => true];
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
            ?>
        <?php endif; ?>
        <?php if ($requests === []): ?>
            <p class="text-muted mb-0">Aucune demande en attente.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                    <tr>
                        <th>Client</th>
                        <th>Demande reçue</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($requests as $request): ?>
                        <tr>
                            <td>
                                <strong><?= \Vroum\Support\View::escape($request['display_name']) ?></strong><br>
                                <?= \Vroum\Support\View::escape($request['email']) ?>
                            </td>
                            <td><?= \Vroum\Support\View::escape($request['requested_at']) ?></td>
                            <td>
                                <form method="post"
                                      action="/admin/password-reset-requests/<?= (int) $request['id'] ?>/approve">
                                    <input type="hidden" name="_csrf"
                                           value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                                    <button class="btn btn-primary btn-sm" type="submit" data-loading="Envoi du lien en cours…">
                                        Approuver et envoyer le lien
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
