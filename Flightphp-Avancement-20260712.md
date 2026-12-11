# Suivi d'avancement du binôme

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (nom, prénom) | Fabrice-fna |
| ETU 1 (numéro étudiant du membre 1) | 4251 |
| Membre 2 (nom, prénom) | eraina47 |
| ETU 2 (numéro étudiant du membre 2) | 4284 |
| Contexte choisi (gargote, papeterie, autre) | Location de voiture |
| Nom du projet | Vroum |
| Adresse du dépôt Git | https://github.com/eraina47/Vroum |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Organisation du binôme | En cours | — |
| 2 | Environnement installé | En cours | — |
| 3 | Premier « Hello » avec Flight | Terminé | 2026-12-08 |
| 4 | Cahier des charges lu et note de recherche commencée | En cours | — |
| 5 | Modèle de données et base SQLite | Terminé | 2026-12-08 |
| 6 | Première entité de bout en bout (clients) | Terminé | 2026-12-09 |
| 7 | Authentification et rôles | Terminé | 2026-12-08 |
| 8 | Maquettes et retours visuels | En cours | — |
| 9 | Jalon de fin de séance | En cours | — |

---

## Étape 1 : Organisation du binôme

- [x] Contexte et nom du projet choisis
- [x] Dépôt Git partagé créé, les deux membres y ont accès
- [x] `.gitignore` en place (au minimum `vendor/`)
- [ ] Règles de travail écrites (branches, messages de commit) : pas encore écrites dans le dépôt

**Répartition du travail pour cette étape :** voir la répartition à la fin du document. Les règles de branches et de messages de commit ne sont pas écrites.

**Difficultés rencontrées :** aucune difficulté de répartition n'est notée. On remarque que tous les commits du dépôt sont au nom de Fabrice-fna. Il faut que le membre 2 (eraina47) commite aussi, pour que son travail se voie.

---

## Étape 2 : Environnement

- [x] PHP installé (version : 8.2.12)
- [x] Composer installé (version : 2.9.3)
- [x] Extension `pdo_sqlite` présente (vérifiée avec `php -m`)
- [ ] Environnement identique ou comparable chez les deux membres (pas encore vérifié)

**Difficultés rencontrées et solutions trouvées :** le script `lancer.ps1` vérifie PHP 8.2 ou plus, Composer et `pdo_sqlite`. Ensuite il installe les dépendances et prépare la base. On n'a pas comparé avec la machine du second membre.

---

## Étape 3 : Premier « Hello » avec Flight

- [x] FlightPHP installé
- [x] Une première route répond dans le navigateur
- [x] Choix de départ : ~~minimal~~ / squelette (barrer la mention inutile) → squelette
- [ ] Le rôle de chaque dossier ou fichier principal est compris (pas encore vérifié avec le binôme)

**Explication, en 3 lignes, du chemin parcouru par une requête (navigateur, route, réponse) :**

Le navigateur envoie une requête à `public/index.php`, qui démarre Flight, la session et la base, puis charge `routes.php`. Flight cherche la route qui correspond à l'adresse (par exemple `GET /login`) et appelle le contrôleur. Le contrôleur prépare les données et affiche une vue avec `View::render()`, et le navigateur reçoit le HTML.

---

## Étape 4 : Cahier des charges et note de recherche

- [ ] Cahier des charges lu par les deux membres (pas confirmé)
- [x] Rôles et droits de chaque rôle définis (tableau ci-dessous)
- [ ] Réponses aux pistes de recherche commencées (aucune note dans le dépôt)

**Droits par rôle :**

| Action | Visiteur | Utilisateur | Gestionnaire | Administrateur |
|---|---|---|---|---|
| S'inscrire | x | – | – | – |
| Se connecter / se déconnecter | x | x | x | x |
| Voir le catalogue et la fiche d'une voiture | x | x | x | x |
| Faire une réservation et voir les siennes | – | x | x | x |
| Voir les clients | – | x | x | x |
| Voir la liste des véhicules (gestion) | – | – | x | x |
| Créer, modifier, supprimer un véhicule | – | – | x | x |
| Consulter son compte et changer son mot de passe | – | x | x | x |
| Confirmer, refuser, terminer une réservation | – | – | x | x |
| Voir le tableau de bord | – | – | x | x |
| Voir la corbeille et restaurer | – | x | x | x |
| Supprimer définitivement (purge) | – | – | – | x |
| Gérer les comptes et les rôles | – | – | – | x |
| Approuver une demande de nouveau mot de passe | – | – | – | x |

Note : dans notre application, le rôle « utilisateur » est le client qui loue une voiture. Il ne voit que ses propres réservations.

**Pistes de recherche traitées :**

| Piste | Réponse en 3 à 5 lignes | Source consultée |
|---|---|---|
| Pas encore faites | Aucune réponse de recherche n'est notée dans le dépôt. À écrire. | — |

---

## Étape 5 : Modèle de données et base SQLite

- [x] Attributs, types, clés et contraintes définis pour chaque entité
- [x] Schéma du modèle dessiné (image ou fichier ajouté au dépôt) → schéma Mermaid dans `README.md`
- [x] Fichier `schema.sql` écrit
- [x] Fichier `seed.sql` avec des données de démonstration → `database/seed.sql`, chargé par `database/seed.php`
- [x] Base SQLite créée à partir des scripts → `database/vroum.sqlite`
- [x] Connexion PDO fonctionnelle

**Entités retenues et choix importants (clés, contraintes, suppression logique ou non) :**

`user` contient le compte, le rôle, l'e-mail et le mot de passe haché. `customer` est lié au compte. `category` range les véhicules de `product`, qui contient les caractéristiques, le prix par jour, la caution et l'état. `order` contient le client, les dates, les lieux et le statut. `order_line` contient les voitures et le prix par jour copié au moment de la réservation. Les options de location sont reliées aux lignes. Il y a aussi une table `audit_log`. Les clés étrangères, les contraintes `CHECK`, les montants en centimes, les suppressions logiques (`supprime_le`) et les déclencheurs de calcul sont dans `database/schema.sql`.

**Difficultés rencontrées :** la migration vers le modèle de location devait garder les anciennes données, les clés étrangères et les déclencheurs SQLite. Les règles de conversion sont écrites dans le README.

---

## Étape 6 : Première entité de bout en bout (clients)

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Liste | [x] | 2026-12-09 | À confirmer (route `/clients` protégée) |
| Pagination | [x] | 2026-12-09 | À confirmer |
| Détail | [x] | 2026-12-09 | À confirmer (route `/clients/{id}` protégée) |
| Page 404 pour un identifiant inexistant | [x] | 2026-12-09 | À confirmer |
| Formulaire de création avec validation côté serveur | [x] | 2026-12-09 | À confirmer (routes `/clients/new` et POST protégées) |
| Modification | [x] | 2026-12-09 | À confirmer |
| Suppression avec confirmation | [x] | 2026-12-09 | À confirmer (suppression logique par POST) |

**Choix techniques justifiés (organisation du code, gestion des erreurs, validation) :**

Une route appelle le contrôleur, puis le service, puis le dépôt qui parle à la base. Le serveur vérifie toujours les données. Les routes demandent d'être connecté et d'avoir la bonne permission. La suppression normale est logique, et les actions de la corbeille dépendent du rôle.

---

## Étape 7 : Authentification et rôles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Inscription | [x] | 2026-12-08 | ETU 1 (4251) |
| Connexion avec mot de passe haché | [x] | 2026-12-08 | ETU 1 (4251) |
| Déconnexion | [x] | 2026-12-08 | ETU 1 (4251) (route POST protégée) |
| Protection des pages selon le rôle | [x] | 2026-12-08 | ETU 1 (4251) (middleware de permissions) |
| Contrôle des droits sur chaque route | [x] | 2026-12-09 | ETU 1 (4251) (groupes de routes protégés) |

**Test de sécurité réalisé (exemple : changer l'identifiant dans l'adresse) et résultat :**

Les tests de `tests/authorization_test.php` regardent les droits de chaque rôle et l'accès aux réservations d'un autre utilisateur. Les tests de `tests/orders_products_edit_routes_test.php` vérifient qu'un client reçoit 403 sur les actions de gestion. Les tests sont dans le dépôt. Il faut les relancer et noter le résultat ici.

---

## Étape 8 : Maquettes et retours visuels

- [ ] Croquis ou maquettes des écrans principaux ajoutés au dépôt (aucun fichier de maquette)
- [x] Messages de succès et d'erreur présents
- [x] État « liste vide » présent
- [x] Retour après une action via messages de succès/erreur

**Décisions de design prises (couleurs, polices, composants) :** Bootstrap 5.3.9 avec un CDN, page centrée, cartes `card shadow-sm`, alertes de succès et d'erreur, badges pour les états. Pas de charte écrite (logo, couleurs choisies).

---

## Étape 9 : Jalon de fin de séance

- [ ] Dépôt Git propre, avec un historique de commits lisible (des fichiers modifiés ne sont pas commités, et certains messages sont trop courts)
- [x] `README` expliquant comment installer et lancer le projet
- [x] Base SQLite créée par script → `composer db:migrate` / `database/migrate.php`
- [x] Liste des clients affichée depuis la base (route et vue présentes)

**Adresse du dernier commit :** https://github.com/eraina47/Vroum/commit/391e6dbc846e14fad07d98a5de826b31e935bfbb (dernier commit local ; à vérifier après le `push`)

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-08 | Non notée | Connexion, inscription, rôles, modèle de location, catalogue et recherche, réservation | Écrire la note de recherche, faire les maquettes | SMTP pas configuré |
| 2026-12-09 | Non notée | Gestion des clients et des véhicules, corbeille, profil, tableau de bord, gestion des comptes, tests des routes | Tests à la main, test avec une personne extérieure | Rien de noté |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 | ETU 4251 : connexion pour les 4 rôles (admin, gestionnaire, visiteur, client), mot de passe oublié, changement de mot de passe, réservation |
| Membre 2 | ETU 4284 : barre de recherche, page d'accueil, fiche véhicule |

---

## Bilan du binôme

**Points réussis :** l'application a l'authentification et les rôles, la base SQLite de location, le catalogue avec recherche et filtres, la gestion des clients et des véhicules, les réservations, le profil, le tableau de bord et la gestion des comptes. Il y a des tests automatiques dans le dossier `tests/`.

**Difficultés principales du projet :** la migration SQLite devait garder les liens et les déclencheurs. Il manque encore les tests à la main, les maquettes, la note de recherche et un test avec une personne extérieure. L'envoi des e-mails demande un serveur SMTP réglé.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** une requête passe par la route, le contrôleur, le service, puis le dépôt qui parle à SQLite. Le serveur vérifie les données des formulaires. Les permissions protègent les routes et les données de chaque compte. À reformuler par chaque membre avec ses propres mots.

**Points à reprendre avec l'enseignant :** demander ce qu'il attend pour la note de recherche et les maquettes, et comment il veut la démonstration finale.
