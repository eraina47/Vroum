# Vroum

Vroum est une application de location de voitures construite avec FlightPHP et SQLite. Elle propose l'inscription, la connexion, la réinitialisation du mot de passe avec approbation par un administrateur, un catalogue public, la gestion des clients et de la flotte selon les permissions, les réservations, un tableau de bord et les paramètres de profil.

Depuis `/accueil`, les utilisateurs connectés peuvent rechercher une voiture par nom. Le catalogue et les fiches `/voitures/{id}` présentent les véhicules, leurs tarifs, options et disponibilités; le catalogue propose des filtres, le tri et une pagination de 12 voitures. La création de réservation vérifie les disponibilités dans une transaction, associe le client au compte connecté et affiche une référence. Le total est calculé avec le tarif journalier copié dans la réservation et les options (GPS : 5 €/jour, conducteur supplémentaire : 10 € forfaitaires, chauffeur : 50 €/jour). Les gestionnaires peuvent décider des réservations; les actions permises dépendent du rôle. Les voitures peuvent être libérées individuellement à la clôture d'une réservation.

Les écrans de gestion comprennent les listes, détails, formulaires de création et modification des clients, véhicules et réservations, ainsi que la corbeille et les actions de restauration/purge protégées. Le profil permet de modifier les informations du compte et le mot de passe; le changement d'adresse e-mail passe par un lien de confirmation. Le tableau de bord propose des indicateurs et un graphique avec période sélectionnable. L'administration des comptes permet de gérer les rôles et demandes de réinitialisation, et de consulter le journal d'audit.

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

Les comptes de démonstration sont `admin@example.test`, `manager@example.test` et `visitor@example.test` (administrateur, gestionnaire et visiteur). À leur création, ils utilisent tous le mot de passe défini par `VROUM_SEED_PASSWORD`. Le seed ajoute 6 catégories, 12 véhicules, 5 clients et 8 réservations (passées, en cours et futures) depuis `database/seed.sql`; les données de démonstration existantes sont mises à jour sans remplacer les comptes déjà créés.

Les images de véhicules se placent dans `public/images/cars/` sous la forme `{id}.png`. Une image de remplacement (`placeholder.png`) est affichée si le fichier d'un véhicule est absent.

Sans seed, créez un compte depuis la page « Créer un compte ». Une demande de réinitialisation apparaît dans l’espace administrateur; après approbation, un lien est envoyé à l’adresse du compte. Pour l’envoi, configurez le serveur SMTP, l’expéditeur et `VROUM_BASE_URL` dans `.env`.

## Commandes utiles

```powershell
composer db:migrate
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
composer test:audit-log
```

Ces commandes lancent les tests automatisés définis dans `composer.json`.

La base est créée dans `database/vroum.sqlite` à partir de `database/schema.sql`. Les données de démonstration définies dans `database/seed.sql` sont chargées par `database/seed.php`.

Pour générer une base isolée contenant 100 000 réservations et mesurer les requêtes de liste avec `EXPLAIN QUERY PLAN`, lancez `php database/seed_large.php`. Le script refuse d’écraser une base existante; un chemin de base différent peut être fourni en premier argument.

## Modèle de location

La table `product` représente un véhicule. Les montants `price_per_day`, `deposit_amount` et `unit_price_cents` sont stockés en centimes. Le `unit_price_cents` est le tarif journalier copié lors de la réservation. Les options sont associées aux lignes par une relation plusieurs-à-plusieurs; le total est recalculé selon la durée et le mode de facturation des options.



    USER {
        int id PK
        string email UK
    }
    CUSTOMER {
        int id PK
        int user_id FK
        string name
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
    }
    ORDER {
        int id PK
        int customer_id FK
        date pickup_date
        date return_date
        string pickup_location
        string return_location
        string status
    }
    ORDER_LINE {
        int id PK
        int order_id FK
        int product_id FK
        int quantity
        int unit_price_cents
    }
    RENTAL_OPTION {
        int id PK
        string name UK
        int price_cents
        string billing_mode
    }
    ORDER_LINE_RENTAL_OPTION {
        int order_line_id PK, FK
        int rental_option_id PK, FK
    }
```

La migration `database/migrations/20261208_vehicle_rentals.php` est appliquée par `composer db:migrate` et au lancement du projet. Elle conserve les anciens enregistrements : leur marque devient « À compléter », leur ancien nom devient le modèle, leur référence devient la plaque (à remplacer si ce n’est pas une vraie immatriculation), leur prix est repris comme prix journalier, et les catégories non reconnues sont classées en « Citadine » à revoir. Les anciennes commandes conservent leur statut converti; leurs dates sont reprises depuis `ordered_at` (retour le lendemain) et leurs lieux sont initialisés à « À définir ».

La migration `database/migrations/20261208_reservation_pricing.php` ajoute les tarifs et modes de facturation des options, puis met à jour les déclencheurs de total pour les lignes, options et dates. Pour les nouveaux comptes, une fiche client est créée dans la même transaction que le compte.

La migration `database/migrations/20261209_vehicle_release.php` ajoute le suivi des voitures libérées et masque les réservations terminées dans l’espace client sans les retirer de l’historique de gestion.

## Fonctions de gestion

- `GET /dashboard` (permission `view_dashboard`, réservée aux gestionnaires et administrateurs) : 3 indicateurs (réservations du jour, chiffre d'affaires, en attente) et un graphique. Période choisie par `?periode=7j|30j|mois` (liste blanche, `7j` par défaut). Chaque chiffre renvoie vers `/commandes` avec les mêmes filtres (`periode`, `status`, `exclure_annulees=1`) ; liste et tableau de bord partagent la même règle (`supprime_le`, client supprimé, annulées) dans `RecordRepository::applyOrderFilters`. Test : `composer test:dashboard`.
- Profil (permission `manage_profile`) : `GET/POST /profil`, `GET/POST /profil/mot-de-passe`, `POST /profil/email`, `GET/POST /profil/email/confirmation`. Aucun champ `role` n'est accepté, l'ancien mot de passe est obligatoire, le changement d'e-mail est confirmé par lien. Test : `composer test:profile-routes`.

- Administration des comptes (permission `manage_accounts`) : `GET /admin/utilisateurs`, `POST /admin/utilisateurs/{id}/role`, `POST /admin/utilisateurs/{id}/reset-password`, `GET /admin/utilisateurs/{id}/reset-result`. Un administrateur ne peut pas se retirer son propre rôle ni retirer le dernier administrateur actif (garde-fou atomique dans `UserRepository::updateRoleKeepingAnAdministrator`). Test : `composer test:admin-users`.
- Journal d'audit (permission `manage_accounts`) : `GET /admin/journal` affiche les événements paginés, filtrables par acteur, action et dates. Les événements ne contiennent ni mot de passe ni jeton. Test : `composer test:audit-log`.
