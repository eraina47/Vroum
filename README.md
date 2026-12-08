# Vroum

Vroum propose la connexion, la création de compte, la réinitialisation de mot de passe et un catalogue de véhicules en lecture seule. Depuis `/accueil`, le bouton « Rechercher une voiture » ouvre le formulaire dédié `/accueil/recherche`. La recherche permet de filtrer par marque/modèle, catégorie, boîte, carburant, nombre de places, budget et disponibilité, avec tri et pagination de 12 voitures par page. Les dates calculent la disponibilité sur la période et un prix total estimé. Les critères sont conservés dans l'URL et au retour d'une fiche véhicule. Le lieu de retrait demandé est conservé, mais les voitures ne sont pas encore reliées à des agences dans le schéma. Les demandes de réinitialisation sont approuvées par un administrateur.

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
composer test:catalog
composer test:seed
composer test:schema-migration
```

La base est créée dans `database/vroum.sqlite` à partir de `database/schema.sql`. Les données de démonstration définies dans `database/seed.sql` sont chargées par `database/seed.php`.

## Modèle de location

La table `product` représente un véhicule. Les montants `price_per_day`, `deposit_amount` et `unit_price_cents` sont stockés en centimes. Les options de location sont associées aux lignes de réservation par une relation plusieurs-à-plusieurs.

```mermaid
erDiagram
    USER ||--o{ CUSTOMER : owns
    CUSTOMER ||--o{ ORDER : books
    CATEGORY ||--o{ PRODUCT : classifies
    ORDER ||--|{ ORDER_LINE : contains
    PRODUCT ||--o{ ORDER_LINE : reserved_as
    ORDER_LINE ||--o{ ORDER_LINE_RENTAL_OPTION : selects
    RENTAL_OPTION ||--o{ ORDER_LINE_RENTAL_OPTION : included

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
    }
    ORDER_LINE_RENTAL_OPTION {
        int order_line_id PK, FK
        int rental_option_id PK, FK
    }
```

La migration `database/migrations/20261208_vehicle_rentals.php` est appliquée par `composer db:migrate` et au lancement du projet. Elle conserve les anciens enregistrements : leur marque devient « À compléter », leur ancien nom devient le modèle, leur référence devient la plaque (à remplacer si ce n’est pas une vraie immatriculation), leur prix est repris comme prix journalier, et les catégories non reconnues sont classées en « Citadine » à revoir. Les anciennes commandes conservent leur statut converti; leurs dates sont reprises depuis `ordered_at` (retour le lendemain) et leurs lieux sont initialisés à « À définir ».
