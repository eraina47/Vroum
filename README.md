# Vroum

Vroum propose la connexion, la création de compte, la réinitialisation de mot de passe et un catalogue de véhicules en lecture seule. Depuis `/accueil`, une barre permet de rechercher directement par nom de voiture; cliquer sur un résultat ouvre `/voitures/{id}`. La fiche présente les caractéristiques, le prix par jour, la caution, les options, les périodes réservées et les voitures similaires; la réservation est proposée selon les droits et la disponibilité. Une réservation en attente bloque les dates choisies; lorsqu'un gestionnaire la confirme, les voitures concernées deviennent indisponibles jusqu'à ce qu'un administrateur ou gestionnaire les remette disponibles depuis l'accueil. Le client, l'administrateur ou le gestionnaire peut terminer une réservation active : ses voitures sont libérées et elle disparaît de la liste client. Les réservations terminées ou annulées restent consultables dans l'historique de gestion. Dans une réservation de plusieurs voitures, libérer une voiture depuis l'accueil ne modifie pas les autres lignes. La création vérifie les disponibilités dans une transaction, associe chaque réservation au client du compte connecté et affiche une référence de confirmation. Le total inclut les jours loués et les options (GPS : 5 €/jour, conducteur supplémentaire : 10 € forfaitaires, chauffeur : 50 €/jour). L'inscription crée la fiche client liée au nouveau compte. Le catalogue permet aussi de filtrer par marque/modèle, catégorie, boîte, carburant, nombre de places, budget et disponibilité, avec tri et pagination de 12 voitures par page. Les dates calculent la disponibilité sur la période et un prix total estimé. Les critères sont conservés dans l'URL et au retour d'une fiche véhicule. Le lieu de retrait demandé est conservé, mais les voitures ne sont pas encore reliées à des agences dans le schéma. Les demandes de réinitialisation sont approuvées par un administrateur.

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
```

La base est créée dans `database/vroum.sqlite` à partir de `database/schema.sql`. Les données de démonstration définies dans `database/seed.sql` sont chargées par `database/seed.php`.

## Modèle de location

La table `product` représente un véhicule. Les montants `price_per_day`, `deposit_amount` et `unit_price_cents` sont stockés en centimes. Le `unit_price_cents` est le tarif journalier copié lors de la réservation. Les options sont associées aux lignes par une relation plusieurs-à-plusieurs; le total est recalculé selon la durée et le mode de facturation des options.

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
