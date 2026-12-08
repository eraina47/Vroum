<?php

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'cli_bootstrap.php';

load_project_environment();
$seedPassword = getenv('VROUM_SEED_PASSWORD');
if ($seedPassword === false || $seedPassword === '') {
    throw new RuntimeException('Définissez VROUM_SEED_PASSWORD dans .env avant de lancer le seeder.');
}

$passwordAlgorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
$passwordOptions = defined('PASSWORD_ARGON2ID') ? [] : ['cost' => 12];
$passwordHash = password_hash($seedPassword, $passwordAlgorithm, $passwordOptions);
if ($passwordHash === false) {
    throw new RuntimeException('Impossible de hacher le mot de passe de démonstration.');
}

<<<<<<< HEAD
$pdo = connect_database();
$seedPath = __DIR__ . DIRECTORY_SEPARATOR . 'seed.sql';
$seedSql = file_get_contents($seedPath);
=======
$seedSqlPath = __DIR__ . DIRECTORY_SEPARATOR . 'seed.sql';
$seedSql = file_get_contents($seedSqlPath);
>>>>>>> 59368cb9a768e0a1fc6fffcf6127551e12ba403c
if ($seedSql === false) {
    throw new RuntimeException('Impossible de lire database/seed.sql.');
}

<<<<<<< HEAD
$passwordHashToken = '__VROUM_SEED_PASSWORD_HASH__';
if (substr_count($seedSql, $passwordHashToken) === 0) {
    throw new RuntimeException('Le marqueur du mot de passe est absent dans database/seed.sql.');
}

$seedSql = str_replace($passwordHashToken, $pdo->quote($passwordHash), $seedSql);
$pdo->exec($seedSql);
=======
$pdo = connect_database();
$pdo->beginTransaction();
try {
    $insertUser = $pdo->prepare(
        'INSERT INTO "user" (display_name, email, password_hash, role)
         VALUES (:display_name, :email, :password_hash, :role)
         ON CONFLICT (email) DO NOTHING'
    );
    $users = [
        ['name' => 'Administrateur de démonstration', 'email' => 'admin@example.test', 'role' => 'administrateur'],
        ['name' => 'Gestionnaire de démonstration', 'email' => 'manager@example.test', 'role' => 'gestionnaire'],
        ['name' => 'Visiteur de démonstration', 'email' => 'visitor@example.test', 'role' => 'visiteur'],
    ];
    foreach ($users as $user) {
        $insertUser->execute([
            ':display_name' => $user['name'],
            ':email' => $user['email'],
            ':password_hash' => $passwordHash,
            ':role' => $user['role'],
        ]);
    }

    $pdo->exec($seedSql);
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}
>>>>>>> 59368cb9a768e0a1fc6fffcf6127551e12ba403c

echo "Données de démonstration prêtes. Aucun mot de passe ni hash n'a été affiché.\n";
