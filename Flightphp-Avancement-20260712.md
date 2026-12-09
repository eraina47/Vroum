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
| 3 | Premier « Hello » avec Flight | Terminé | — |
| 4 | Cahier des charges lu et note de recherche commencée | En cours | — |
| 5 | Modèle de données et base SQLite | Terminé | 2026-12-08 |
| 6 | Première entité de bout en bout (clients) | Terminé | 2026-12-09 |
| 7 | Authentification et rôles | Terminé | — |
| 8 | Maquettes et retours visuels | En cours | — |
| 9 | Jalon de fin de séance | En cours | — |

---

## Étape 1 : Organisation du binôme

- [x] Contexte et nom du projet choisis
- [x] Dépôt Git partagé créé, les deux membres y ont accès
- [x] `.gitignore` en place (au minimum `vendor/`)
- [ ] Règles de travail écrites (branches, messages de commit; non documentées dans le dépôt)

**Répartition du travail pour cette étape :** Contributions globales indiquées en fin de document; règles de branches et messages de commit non documentées.

**Difficultés rencontrées :** Aucune difficulté de répartition n'est consignée.

---

## Étape 2 : Environnement

- [x] PHP installé (version : 8.2.12)
- [x] Composer installé (version : 2.9.3)
- [x] Extension `pdo_sqlite` présente (vérifiée avec `php -m`)
- [ ] Environnement identique ou comparable chez les deux membres (non vérifié)

**Difficultés rencontrées et solutions trouvées :** Le lanceur PowerShell vérifie PHP 8.2+, Composer et `pdo_sqlite`, installe les dépendances et applique les migrations. La comparaison avec l'environnement du second membre n'est pas vérifiée.

---

## Étape 3 : Premier « Hello » avec Flight

- [x] FlightPHP installé
- [x] Une première route répond dans le navigateur
- [x] Choix de départ : minimal / squelette (barrer la mention inutile) → squelette
- [ ] Le rôle de chaque dossier ou fichier principal est compris (non évalué)

**Explication, en 3 lignes, du chemin parcouru par une requête (navigateur, route, réponse) :**

Le navigateur envoie une requête HTTP à `public/index.php`, qui initialise Flight, la session, la base de données et charge `routes.php`. Flight fait correspondre l'URL à une route définie (ex. `GET /login`) et appelle la méthode du contrôleur concerné. Le contrôleur prépare les données et rend une vue via `View::render()`, qui retourne le HTML au navigateur.

---

## Étape 4 : Cahier des charges et note de recherche

- [ ] Cahier des charges lu par les deux membres (non confirmé)
- [x] Rôles et droits de chaque rôle définis (tableau ci-dessous)
- [ ] Réponses aux pistes de recherche commencées (note non présente dans le dépôt)

**Droits par rôle :**

| Action | Visiteur | Utilisateur | Gestionnaire | Administrateur |
|---|---|---|---|---|
| S'inscrire | x | – | – | – |
| Se connecter / se déconnecter | x | x | x | x |
| Consulter son compte | – | x | x | x |
| Changer son mot de passe | – | x | x | x |
| Gérer les comptes et rôles | – | – | – | x |
| Réinitialiser un mot de passe | – | – | – | x |

**Pistes de recherche traitées :**

| Piste | Réponse en 3 à 5 lignes | Source consultée |
|---|---|---|
| Non documentée | Aucune réponse de recherche n'est consignée dans le dépôt. | — |

---

## Étape 5 : Modèle de données et base SQLite

- [x] Attributs, types, clés et contraintes définis pour chaque entité
- [x] Schéma du modèle dessiné (image ou fichier ajouté au dépôt)
- [x] Fichier `schema.sql` écrit
- [x] Fichier `seed.sql` avec des données de démonstration → `database/seed.php`
- [x] Base SQLite créée à partir des scripts → `database/vroum.sqlite`
- [x] Connexion PDO fonctionnelle

**Entités retenues et choix importants (clés, contraintes, suppression logique ou non) :**

`user` porte le compte, son rôle, son courriel et le hash du mot de passe; `customer` est lié au compte. `category` classe les véhicules de `product`, qui contient les caractéristiques, le tarif journalier, la caution et l'état. `order` porte le client, les dates, les lieux et le statut; `order_line` porte les voitures et le prix journalier figé; les options de location sont reliées aux lignes. Les clés étrangères, contraintes `CHECK`, montants en centimes, suppressions logiques et déclencheurs de calcul sont définis dans `database/schema.sql`.

**Difficultés rencontrées :** La migration du modèle de location devait préserver les données existantes, les clés étrangères et les déclencheurs SQLite; les migrations et les règles de conversion sont documentées dans le README.

---

## Étape 6 : Première entité de bout en bout (clients)

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Liste | [x] | 2026-12-09 | Route `/clients` protégée |
| Pagination | [x] | 2026-12-09 | Liste paginée |
| Détail | [x] | 2026-12-09 | Route `/clients/{id}` protégée |
| Page 404 pour un identifiant inexistant | [x] | 2026-12-09 | Réponse d'erreur prévue par le routage |
| Formulaire de création avec validation côté serveur | [x] | 2026-12-09 | Routes `/clients/new` et POST protégées |
| Modification | [x] | 2026-12-09 | Routes d'édition et POST protégées |
| Suppression avec confirmation | [x] | 2026-12-09 | Suppression logique par POST protégée |

**Choix techniques justifiés (organisation du code, gestion des erreurs, validation) :**

Les routes délèguent au contrôleur puis au service et au dépôt; les données sont validées côté serveur. Les routes sont protégées par authentification et permissions. La suppression normale est logique et les actions de corbeille sont restreintes par rôle.

---

## Étape 7 : Authentification et rôles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Inscription | [x] | — | Contrôleur et routes présents |
| Connexion avec mot de passe haché | [x] | — | Authentification avec hash |
| Déconnexion | [x] | — | Route POST protégée |
| Protection des pages selon le rôle | [x] | — | Middleware de permissions |
| Contrôle des droits sur chaque route | [x] | — | Groupes de routes protégés |

**Test de sécurité réalisé (exemple : changer l'identifiant dans l'adresse) et résultat :**

Les tests d'autorisation présents dans `tests/authorization_test.php` vérifient les permissions par rôle et l'accès aux réservations d'un autre utilisateur. Les tests existent dans le dépôt; leur exécution lors de cette mise à jour n'est pas affirmée.

---

## Étape 8 : Maquettes et retours visuels

- [ ] Croquis ou maquettes des écrans principaux ajoutés au dépôt (aucun fichier de maquette identifié)
- [x] Messages de succès et d'erreur présents
- [x] État « liste vide » présent
- [x] Retour après une action via messages de succès/erreur

**Décisions de design prises (couleurs, polices, composants) :** Bootstrap 5.3.9 via CDN, mise en page conteneur centrée, cartes `card shadow-sm`, alertes de succès/erreur, badges d'état.

---

## Étape 9 : Jalon de fin de séance

- [ ] Dépôt Git propre, avec un historique de commits lisible (modifications locales non commitées)
- [x] `README` expliquant comment installer et lancer le projet
- [x] Base SQLite créée par script → `composer db:migrate` / `database/migrate.php`
- [x] Liste des clients affichée depuis la base (route et vue présentes)

**Adresse du dernier commit :** https://github.com/eraina47/Vroum/commit/461b33eb434b63d74f3dbdaa821c02a11477cb58 (dernier commit connu; l'état local comprend des modifications non commitées)

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-08–09 | Non consignée | Modèle de location, catalogue/recherche, réservation, gestion des clients et véhicules, profil, tableau de bord, administration des comptes; routes et tests correspondants présents | Vérifications manuelles, livrables de recherche et maquettes, recette UX | SMTP externe et validation manuelle non documentés |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 | ETU 4251 : contributions indiquées dans le suivi détaillé (authentification, réservations et gestion) |
| Membre 2 | ETU 4284 : contributions indiquées dans le suivi détaillé (recherche, accueil et fiches véhicules) |

---

## Bilan du binôme

**Points réussis :** Le dépôt contient l'authentification et les rôles, le modèle SQLite de location, un catalogue avec recherche et filtres, les routes de gestion des clients et véhicules, la création et le suivi des réservations, le profil, le tableau de bord et l'administration des comptes. Les tests automatisés associés sont présents dans `tests/`.

**Difficultés principales du projet :** La migration SQLite devait préserver les relations et déclencheurs. La recette manuelle, les livrables de maquettes et de recherche, et la validation par une personne extérieure ne sont pas consignés. L'envoi des courriels dépend d'un serveur SMTP configuré.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** Le code montre le parcours d'une requête HTTP vers une route, un contrôleur, un service puis un dépôt PDO/SQLite. Les formulaires sont validés côté serveur; les permissions protègent les routes et les données associées aux comptes.

**Points à reprendre avec l'enseignant :** Les critères de validation pour les livrables de recherche et maquettes, ainsi que la démonstration manuelle finale, restent à confirmer.
