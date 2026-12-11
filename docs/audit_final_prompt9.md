# Audit final — Prompts 7 à 9

**Périmètre :** copie de travail issue de `Vroum.zip`, après les changements des prompts 7 et 8. Audit effectué le 11 décembre 2026. Ce document rapporte les résultats observés ; il ne marque pas les vérifications manuelles comme faites.

## 1. Secrets et fichiers de configuration

- `.env` n’est pas suivi par Git et est ignoré par `.gitignore`.
- Le fichier `.env.example`, qui est suivi, contient des valeurs non vides pour `VROUM_SEED_PASSWORD`, `VROUM_SMTP_HOST`, `VROUM_SMTP_USERNAME` et `VROUM_SMTP_PASSWORD`. Ces affectations apparaissent aussi dans l’historique. Leur apparence seule ne permet pas de confirmer qu’il s’agit de simples exemples ou de vrais identifiants ; elles sont donc à vérifier avant remise.
- L’archive fournie contient aussi un `.env` ignoré par Git. Ne pas remettre l’archive complète avec ce fichier. Si les valeurs correspondent à de vrais accès, renouveler les identifiants SMTP et vérifier les autres services concernés.
- `app/Services/PhpMailTransport.php` lit la configuration depuis l’environnement ; le scan n’y a pas trouvé de valeur SMTP en dur. Le scan historique a trouvé des correspondances de configuration dans le fichier d’exemple, pas de clé privée détectée.
- Aucun mot de passe ni secret n’est reproduit dans ce rapport.

## 2. Routes et rôles

`routes.php` contient 62 déclarations de route. Les routes suivantes sont volontairement publiques : pages du catalogue, formulaires d’authentification/inscription et parcours de vérification/réinitialisation. Les modifications de compte dans les parcours publics vérifient CSRF, jeton et/ou limite de demandes côté contrôleur/service. Les routes de gestion sont rattachées à `AuthMiddleware` et à une permission `RoleMiddleware`.

| Méthode et route(s) | Protection / rôles effectifs |
|---|---|
| `GET /`, `GET /visiter`, `GET /catalogue` | Public |
| `GET/POST /login`, `GET/POST /register` | Public ; CSRF pour les POST, authentification et rôle attribué côté serveur |
| `GET/POST /verifier-email/@token`, `POST /renvoyer-verification` | Public ; jeton/CSRF et limite de renvoi contrôlés |
| `GET/POST /forgot-password` | Public ; CSRF et limitation des demandes contrôlés |
| `GET /accueil`, `GET /accueil/recherche` | Authentification ; tout compte connecté |
| `GET /clients/`, `GET /clients/@id` | `customers.view` : utilisateur, gestionnaire, administrateur |
| `GET /clients/new`, `POST /clients/` | `customers.create` : utilisateur, gestionnaire, administrateur |
| `GET /clients/@id/edit`, `POST /clients/@id` | `customers.modify` : utilisateur, gestionnaire, administrateur ; données limitées au périmètre permis |
| `POST /clients/@id/delete` | `customers.delete` : utilisateur, gestionnaire, administrateur |
| `POST /clients/@id/restore` | `manage_trash` + `customers.delete` : utilisateur, gestionnaire, administrateur |
| `GET /produits/`, `GET /produits/@id` | `products.manage` : gestionnaire, administrateur |
| `GET /produits/new`, `POST /produits/` | `products.create` : gestionnaire, administrateur |
| `GET /produits/@id/edit`, `POST /produits/@id` | `products.modify` : gestionnaire, administrateur |
| `POST /produits/@id/delete` | `products.delete` : gestionnaire, administrateur |
| `POST /produits/@id/restore` | `manage_trash` + `products.delete` : gestionnaire, administrateur |
| `GET /voitures/@id` | Public ; la permission `products.view` est aussi accordée aux quatre rôles connectés |
| `POST /voitures/@id/disponibilite` | `products.modify` : gestionnaire, administrateur |
| `GET /commandes/historique` | `orders.view` au middleware, puis gestionnaire/administrateur exigé dans le contrôleur |
| `GET /commandes/`, `GET /commandes/@id`, `GET /commandes/@id/confirmation` | `orders.view` : utilisateur, gestionnaire, administrateur ; les réservations restent filtrées selon l’accès du compte |
| `GET /dashboard` | `view_dashboard` : gestionnaire, administrateur ; cette route est déclarée deux fois à l’identique |
| `POST /commandes/@id/decision`, `POST /commandes/@id/terminer` | `orders.modify` au middleware ; gestionnaire/administrateur exigé dans le contrôleur |
| `POST /commandes/@id/annuler` | `orders.modify` : utilisateur, gestionnaire, administrateur ; contrôle de propriété et de transition |
| `GET /commandes/@id/edit`, `POST /commandes/@id` | `orders.modify` : utilisateur, gestionnaire, administrateur ; contrôle de propriété |
| `GET /commandes/nouveau/`, `POST /commandes/` | `orders.create` : utilisateur, gestionnaire, administrateur |
| `POST /commandes/@id/delete` | `orders.delete` : utilisateur, gestionnaire, administrateur |
| `POST /commandes/@id/restore` | `manage_trash` + `orders.delete` : utilisateur, gestionnaire, administrateur |
| `GET /corbeille/` | `manage_trash` : utilisateur, gestionnaire, administrateur |
| `POST /corbeille/@entity/@id/purge` | `manage_trash` + `purge_trash` : administrateur |
| `GET/POST /profil/mot-de-passe` | Authentification (mode changement imposé compris) + `manage_profile` |
| `GET/POST /profil/`, `POST /profil/email`, `GET/POST /profil/email/confirmation` | Authentification + `manage_profile` |
| `POST /logout/` | Authentification ; tout compte connecté |
| `GET /admin/utilisateurs/`, `POST /admin/utilisateurs/@id/role`, `POST /admin/utilisateurs/@id/reset-password`, `GET /admin/utilisateurs/@id/reset-result` | `manage_accounts` : administrateur |
| `GET /admin/journal/` | `manage_accounts` : administrateur |

**Constat :** aucune route de gestion sensible sans middleware n’a été repérée. Les pages publiques liées à l’authentification restent sans `AuthMiddleware` par conception ; leurs opérations POST utilisent des contrôles côté contrôleur/service. Le doublon `GET /dashboard` est à supprimer dans une correction future.

## 3. Base recréée

La copie de travail ne contenait pas `database/vroum.sqlite`. Migration et seed ont donc été exécutés sur une base neuve :

- `php database/migrate.php` — réussite : « Base de données prête. »
- `php database/seed.php` — réussite : « Données de démonstration prêtes. »

Le mot de passe seed utilisé pour cet essai était temporaire, généré en mémoire pour le processus et non affiché ni écrit dans `.env`.

## 4. Fonctions restant à finir / vérifier

- Les alertes de stock bas et de réservation en retard ne sont pas présentes dans le tableau de bord (les indicateurs et le graphique existent).
- Les maquettes visuelles restent à dessiner ; `docs/maquettes.md` n’est qu’une liste des quatre écrans.
- La note de recherche est structurée et sourcée dans `docs/note_recherche.md` ; le binôme doit relire et ajouter ses propres observations.
- Le test manuel DevTools > Network > Offline n’a pas été effectué.
- Les essais réels sur téléphone et ordinateur et la démonstration devant le groupe ne sont pas attestés.
- Le README historique déclarait certaines fonctions absentes alors que des routes et tests correspondants existent. Toutefois, le test HTTP de vérification d’e-mail échoue encore ; ne pas déclarer ce parcours complètement validé avant correction.

## 5. Tests automatisés

**Bilan : 17 réussis, 7 échoués sur 24.**

Échecs observés :

- `catalog_filters_test.php` — budget du séjour avec dates.
- `catalog_test.php` — contenu/statuts attendus sur l’accueil.
- `customers_routes_test.php` — redirection anonyme vers la connexion.
- `email_verification_test.php` — bandeau et bouton de renvoi visibles sur le formulaire de réservation.
- `navigation_test.php` — réponse générique 500 au démarrage.
- `orders_products_edit_routes_test.php` — redirection anonyme depuis l’édition d’un produit.
- `trash_routes_test.php` — jeton CSRF introuvable sur la connexion.

Les tests ciblés `profile_test.php`, `profile_routes_test.php` et `records_test.php` passent. Les tests couvrent l’enregistrement/relecture des préférences, le refus d’une valeur invalide et l’absence de seconde réservation pour une clé idempotente répétée.

## Première correction proposée

Vérifier d’abord si les valeurs non vides de `.env.example` et du `.env` fourni sont factices. Si une valeur correspond à un compte réel, la retirer du dépôt/paquet et renouveler le secret concerné. Si toutes sont des exemples, les remplacer par des valeurs explicitement factices ou vides. Ne pas réécrire l’historique Git avant d’avoir confirmé qu’un vrai secret y a été commité.
