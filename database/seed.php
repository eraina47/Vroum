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

$seedSqlPath = __DIR__ . DIRECTORY_SEPARATOR . 'seed.sql';
$seedSql = file_get_contents($seedSqlPath);
if ($seedSql === false) {
    throw new RuntimeException('Impossible de lire database/seed.sql.');
}

$pdo = connect_database();
$passwordHashToken = '__VROUM_SEED_PASSWORD_HASH__';
if (substr_count($seedSql, $passwordHashToken) === 0) {
    throw new RuntimeException('Le marqueur du mot de passe est absent dans database/seed.sql.');
}

$seedSql = str_replace($passwordHashToken, $pdo->quote($passwordHash), $seedSql);
$pdo->exec($seedSql);

echo "Données de démonstration prêtes. Aucun mot de passe ni hash n'a été affiché.\n";
