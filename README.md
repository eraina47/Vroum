# Vroum

Vroum propose la connexion, la création de compte, la réinitialisation de mot de passe et un catalogue public en lecture seule. La connexion reste sur l’écran de connexion; les demandes de réinitialisation sont approuvées par un administrateur.

## Prérequis

- PHP 8.2 ou supérieur, avec `pdo_sqlite`
- Composer
- PowerShell sous Windows

## Installer et lancer sous Windows

Depuis la racine du dépôt :

```powershell
.\lancer.ps1
```

Le script copie `.env.example` vers `.env` si nécessaire, installe les dépendances, crée/met à jour la base SQLite, puis démarre le serveur PHP à l'adresse <http://127.0.0.1:8000>. Arrêtez-le avec `Ctrl+C`.

Pour créer également les comptes et données de démonstration, définissez d'abord `VROUM_SEED_PASSWORD` dans `.env`, puis lancez :

```powershell
.\lancer.ps1 -Seed
```

Les comptes de démonstration sont `admin@example.test`, `manager@example.test` et `visitor@example.test`. Ils utilisent tous le mot de passe défini par `VROUM_SEED_PASSWORD`. Le seed ne remplace pas les comptes déjà existants.

Sans seed, créez un compte depuis la page « Créer un compte ». Une demande de réinitialisation apparaît dans l’espace administrateur; après approbation, un lien est envoyé à l’adresse du compte. Pour l’envoi, configurez le serveur SMTP, l’expéditeur et `VROUM_BASE_URL` dans `.env`.

## Commandes utiles

```powershell
composer db:migrate
composer test:auth
composer test:authorization
composer test:profile
composer test:password-reset
composer test:records
```

La base est créée dans `database/vroum.sqlite` à partir de `database/schema.sql`. Les données de démonstration sont ajoutées par `database/seed.php`.
