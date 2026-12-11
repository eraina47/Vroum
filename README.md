# Vroum

Vroum est une application de location de voitures. Elle est faite avec FlightPHP et SQLite.

Ce que l'application sait faire :

- s'inscrire et se connecter ;
- demander un nouveau mot de passe (l'administrateur approuve, puis un lien est envoyé par e-mail) ;
- voir le catalogue public ;
- gérer les clients et les véhicules, selon le rôle ;
- faire des réservations ;
- voir un tableau de bord ;
- changer son profil et son mot de passe.

## Ce qu'on peut faire sur le site

Après la connexion, on arrive sur `/accueil`. On peut y chercher une voiture par son nom. Le catalogue et les fiches `/voitures/{id}` montrent les véhicules, leurs prix, leurs options et leurs disponibilités. Le catalogue a des filtres, un tri et 12 voitures par page.

Quand on crée une réservation :

- le serveur vérifie que les voitures sont libres, dans une transaction ;
- la réservation est liée au compte connecté ;
- une référence s'affiche à la fin.

Le total se calcule avec le prix par jour copié dans la réservation, plus les options :

| Option | Prix |
|---|---|
| GPS | 20 000 Ar par jour |
| Conducteur supplémentaire | 40 000 Ar (forfait) |
| Chauffeur | 100 000 Ar par jour |

Les gestionnaires peuvent confirmer ou refuser une réservation. Les actions possibles dépendent du rôle. On peut libérer chaque voiture quand la réservation se termine.

Les écrans de gestion sont :

- les listes, les détails et les formulaires (création et modification) des clients, des véhicules et des réservations ;
- la corbeille, avec la restauration et la suppression définitive (protégées par rôle) ;
- le profil : on peut changer son nom et son mot de passe. Pour changer d'adresse e-mail, il faut confirmer avec un lien ;
- le tableau de bord : 3 chiffres et un graphique, avec une période au choix ;
- l'administration des comptes : on change les rôles et on approuve les demandes de nouveau mot de passe.

## Ce qui n'est pas encore fini

- Les alertes de stock bas et de réservations en retard ne sont pas présentes dans le tableau de bord. Les indicateurs et le graphique existent ; voir `docs/maquettes.md` pour la zone à concevoir.
- Les maquettes visuelles ne sont pas dessinées. `docs/maquettes.md` est seulement la liste des écrans et des contenus attendus.
- `docs/note_recherche.md` contient une question, des sources et un plan de recherche ; le binôme doit relire la synthèse et compléter ses observations personnelles.
- Le scénario DevTools > Network > Offline de `docs/scenario_demo_niveau3.md` n'a pas encore été exécuté manuellement.
- Le dernier audit a trouvé 7 tests en échec sur 24. Les fichiers concernés sont `catalog_filters_test.php`, `catalog_test.php`, `customers_routes_test.php`, `email_verification_test.php`, `navigation_test.php`, `orders_products_edit_routes_test.php` et `trash_routes_test.php`. Corriger ou expliquer chaque échec avant de déclarer la suite complète verte.
- La vérification d'e-mail à l'inscription et le journal d'audit ont des routes et des tests dans le dépôt, mais le test de parcours de vérification d'e-mail échoue encore ; ne pas les déclarer entièrement validés avant ce diagnostic.
- Les essais complets sur téléphone et ordinateur, ainsi que le résultat de la démonstration, restent à renseigner par le binôme : …
## Ce qu'il faut avoir installé

- PHP 8.2 ou plus, avec `pdo_sqlite`
- Composer
- PowerShell (Windows) pour le script de lancement

## Installer et lancer sous Windows

Depuis la racine du dépôt :

```powershell
.\lancer.ps1
```

Le script fait ces étapes :

1. Il copie `.env.example` vers `.env` si `.env` n'existe pas.
2. Il installe les dépendances.
3. Il crée ou met à jour la base SQLite.
4. Il démarre le serveur PHP sur <http://127.0.0.1:8000>.

Pour arrêter le serveur, appuyer sur `Ctrl+C`.

Pour créer aussi les comptes et les données de démonstration, écrire d'abord `VROUM_SEED_PASSWORD` dans `.env`, puis lancer :

```powershell
.\lancer.ps1 -Seed
```

Les comptes de démonstration sont :

| Compte | Rôle |mdp|
|---|---|
| `admin@example.test` | administrateur |1234
| `manager@example.test` | gestionnaire |1234


Ils ont tous le mot de passe écrit dans `VROUM_SEED_PASSWORD` au moment de leur création. Le seed ajoute 6 catégories, 12 véhicules, 6 clients et 10 réservations (passées, en cours et à venir). Il lit `database/seed.sql`. Si les données de démonstration existent déjà, elles sont mises à jour, mais les comptes déjà créés ne sont pas remplacés.

## Lancer sans PowerShell

Ce sont les mêmes étapes que dans `lancer.ps1`, à la main :

```bash
composer install
php database/migrate.php
php database/seed.php          # seulement si on veut les données de démonstration
php -S 127.0.0.1:8000 -t public public/index.php
```

## Les images des voitures

Les 12 photos de démonstration sont dans `public/images/cars/`.

Pour ajouter une photo :

1. Repérer le numéro du véhicule (par exemple `13` pour `/voitures/13`).
2. Copier l'image au format PNG sous le nom `public/images/cars/13.png`.
3. Recharger la page. Le champ « Chemin de l'image » peut rester vide.

Si le fichier manque, le site affiche `placeholder.png`.

## Envoi des e-mails

L'application envoie de vrais e-mails avec PHPMailer et un serveur SMTP. Il n'y a pas de mode simulé. Les e-mails servent pour :

- le lien de nouveau mot de passe (après l'approbation de l'administrateur) ;
- le lien de confirmation d'un changement d'adresse e-mail.

Pour que l'envoi marche, il faut remplir dans `.env` : le serveur SMTP, l'adresse de l'expéditeur et `VROUM_BASE_URL`. Les liens ne sont acceptés qu'en `https`, sauf pour `localhost` et `127.0.0.1`. Si on n'a pas lancé le seed, on crée un compte avec « Créer un compte ». Une demande de nouveau mot de passe apparaît chez l'administrateur. Après son approbation, le lien est envoyé à l'adresse du compte.

Règles de sécurité du lien de nouveau mot de passe :

- le jeton est aléatoire et on garde seulement son empreinte (SHA-256) ;
- il est valable 60 minutes ;
- il ne marche qu'une seule fois ;
- la réponse est la même que le compte existe ou non ;
- le nombre de demandes est limité (5 par compte et par IP, puis blocage de 15 minutes).

## Lancer les tests

```powershell
composer db:migrate
composer test:ariary
composer test:auth
composer test:authorization
composer test:profile
composer test:password-reset
composer test:records
composer test:availability
composer test:vehicle-release
composer test:catalog
composer test:seed
composer test:schema-migration
composer test:customers-routes
composer test:trash
composer test:dashboard
composer test:admin-users
composer test:profile-routes
```

Chaque commande lance un fichier de `tests/`, défini dans `composer.json`. (`composer db:migrate` n'est pas un test : elle prépare la base.)

La base est créée dans `database/vroum.sqlite` avec `database/schema.sql`. Les données de démonstration viennent de `database/seed.sql`, chargé par `database/seed.php`.

## Le modèle de données

Dans la table `product`, chaque ligne est un véhicule. Les montants `price_per_day`, `deposit_amount` et `unit_price_ariary` sont des nombres entiers en Ariary. `unit_price_ariary` est le prix par jour copié au moment de la réservation. Les options sont reliées aux lignes de réservation par une relation plusieurs-à-plusieurs. Le total se recalcule avec la durée et le mode de facturation des options.



    USER {
        int id PK
        string display_name
        string email UK
        string password_hash
        string role
        string pending_email
    }
    CUSTOMER {
        int id PK
        int user_id FK
        string name
        string supprime_le
    }
    CATEGORY {
        int id PK
        string name UK
    }
    PRODUCT {
        int id PK
        int category_id FK
        string brand
        string model
        int year
        int seats
        string transmission
        string fuel
        int doors
        int luggage
        boolean air_conditioning
        int price_per_day
        int deposit_amount
        string image_path
        string status
        string plate_number UK
        string supprime_le
    }
    ORDER {
        int id PK
        string reference UK
        int customer_id FK
        date pickup_date
        date return_date
        string pickup_location
        string return_location
        string status
        int total_ariary
        string supprime_le
    }
    ORDER_LINE {
        int id PK
        int order_id FK
        int product_id FK
        int quantity
        int unit_price_ariary
        string released_at
    }
    RENTAL_OPTION {
        int id PK
        string name UK
        int price_ariary
        string billing_mode
    }
    ORDER_LINE_RENTAL_OPTION {
        int order_line_id PK, FK
        int rental_option_id PK, FK
    }
    AUDIT_LOG {
        int id PK
        int actor_id FK
        string entity_type
        int entity_id
        string action
        string details
        string created_at
    }
```

La migration `database/migrations/20261208_vehicle_rentals.php` est lancée par `composer db:migrate` et au démarrage du projet. Elle garde les anciens enregistrements :

- leur marque devient « À compléter » ;
- leur ancien nom devient le modèle ;
- leur référence devient la plaque (à remplacer si ce n'est pas une vraie plaque) ;
- leur prix devient le prix par jour ;
- les catégories inconnues passent en « Citadine », à revoir.

Les anciennes commandes gardent leur statut converti. Leur date de départ vient de `ordered_at`, le retour est le lendemain, et les lieux sont « À définir ».

La migration `database/migrations/20261208_reservation_pricing.php` ajoute les prix et les modes de facturation des options. Elle met aussi à jour les déclencheurs qui calculent le total (lignes, options et dates). Pour un nouveau compte, la fiche client est créée en même temps que le compte, dans la même transaction.

La migration `database/migrations/20261209_vehicle_release.php` ajoute le suivi des voitures libérées. Elle cache les réservations terminées pour le client, mais elles restent dans l'historique de gestion.

## Les pages de gestion

- `GET /dashboard` (permission `view_dashboard`, pour les gestionnaires et les administrateurs) : 3 chiffres (réservations du jour, chiffre d'affaires, en attente) et un graphique. La période se choisit avec `?periode=7j|30j|mois` (`7j` par défaut, seules ces valeurs sont permises). Chaque chiffre est un lien vers `/commandes` avec les mêmes filtres (`periode`, `status`, `exclure_annulees=1`). La liste et le tableau de bord utilisent la même règle dans `RecordRepository::applyOrderFilters`. Test : `composer test:dashboard`.
- Profil (permission `manage_profile`) : `GET/POST /profil`, `GET/POST /profil/mot-de-passe`, `POST /profil/email`, `GET/POST /profil/email/confirmation`. Aucun champ `role` n'est accepté, il faut l'ancien mot de passe, et le changement d'e-mail se confirme avec un lien. Test : `composer test:profile-routes`.
- Administration des comptes (permission `manage_accounts`) : `GET /admin/utilisateurs`, `POST /admin/utilisateurs/{id}/role`, `POST /admin/utilisateurs/{id}/reset-password`, `GET /admin/utilisateurs/{id}/reset-result`. Un administrateur ne peut pas se retirer son propre rôle ni retirer le dernier administrateur actif (c'est vérifié dans `UserRepository::updateRoleKeepingAnAdministrator`). Test : `composer test:admin-users`.
- Mot de passe oubli� (public) : `GET /forgot-password` puis `POST /forgot-password`. Le client saisit son e-mail, son nouveau mot de passe et la confirmation ; le changement est imm�diat, sans validation par un administrateur.

## E-mails

� l�inscription, un lien de v�rification d�adresse est envoy� et expire apr�s 24 heures. Une adresse v�rifi�e est n�cessaire pour r�server. Les comptes pr�sents lors de la migration et les comptes de d�monstration sont consid�r�s comme v�rifi�s. Le bandeau permet de renvoyer le lien; les demandes sont limit�es et re�oivent toujours une r�ponse neutre. Le changement d�adresse depuis le profil est �galement confirm� par lien. Configurez le serveur SMTP, l�exp�diteur et VROUM_BASE_URL dans .env.
