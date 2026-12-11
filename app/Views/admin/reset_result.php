<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-3">Mot de passe temporaire</h1>
        <p>Transmettez ce mot de passe à l’utilisateur par un canal sûr. Il devra le remplacer à sa prochaine connexion.</p>
        <?php
        $feedback = [
            'state' => 'warning',
            'message' => 'Transmettez ce mot de passe à l’utilisateur par un canal sûr.',
        ];
        require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php';
        ?>
        <p><code><?= \Vroum\Support\View::escape($temporaryPassword) ?></code></p>
        <p>Cette valeur ne sera affichée qu’une fois. Ne la partagez pas dans un canal public.</p>
        <a class="btn btn-primary" href="/admin/utilisateurs">Retour à la gestion des comptes</a>
    </div>
</section>
