# Suivi d'avancement du binôme : niveau 2

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.
> L'usage de l'IA est autorisé. Chaque usage se déclare dans la section « Usage de l'IA » et chaque code généré doit être compris, testé et expliqué par les deux membres.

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

## Prérequis : niveau 1 validé

- [x] Inscription, connexion et déconnexion fonctionnent (mot de passe haché)
- [x] Les rôles et la protection des routes fonctionnent
- [x] Les clients : liste, détail, création, modification et suppression logique avec confirmation
- [x] La base SQLite est créée depuis `database/schema.sql` et les données de démonstration sont générées par `database/seed.php`
- [x] Le `README` permet de lancer le projet

**Points du niveau 1 encore fragiles à corriger avant de continuer :** les routes de gestion sont protégées et il y a des tests de routes dans `tests/`. Mais on n'a pas noté de test à la main dans le navigateur, ni de test avec des utilisateurs. L'envoi des e-mails (mot de passe oublié, changement d'adresse) demande un vrai serveur SMTP, et on ne l'a pas encore testé.

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Véhicules et catégories | Terminé | 2026-12-09 |
| 2 | Réservations et lignes de réservation | Terminé | 2026-12-09 |
| 3 | Tri, recherche et filtres | En cours | — |
| 4 | Formulaires complets | En cours | — |
| 5 | Suppression logique et suppression définitive | Terminé | 2026-12-09 |
| 6 | Tableau de bord | Terminé | 2026-12-09 |
| 7 | Profil et paramètres | Terminé | 2026-12-09 |
| 8 | Navigation et retours à l'utilisateur | En cours | — |
| 9 | Design finalisé | En cours | — |
| 10 | Jalon final et démonstration | En cours | — |

Une étape est « Terminé » quand toutes ses cases sont cochées. Les étapes « En cours » ont encore des cases vides, expliquées dans chaque étape plus bas. Aucun test à la main n'est noté nulle part : les vérifications viennent des tests automatiques.

---

## Étape 1 : Produits et catégories

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `category` et `product` (voiture) ajoutées au schéma | [x] | 2026-12-08 | 4251 |
| Liste des véhicules avec leur catégorie | [x] | 2026-12-08 | 4251 |
| Détail d'un véhicule (fiche publique `/voitures/{id}`) | [x] | 2026-12-08 | 4284 |
| Création d'un véhicule par un gestionnaire ou administrateur | [x] | 2026-12-08 | À confirmer (formulaire et route protégés par le rôle) |
| Modification d'un véhicule | [x] | 2026-12-09 | À confirmer (formulaire et route POST protégés) |
| Droits : lecture publique en mode visiteur | [x] | 2026-12-08 | 4284 |

**Choix de modélisation justifiés (clés étrangères, contraintes sur le prix et le stock) :**

`product` est une voiture. Elle est reliée à `category` par `category_id`. Il y a six catégories, limitées par un `CHECK`. La plaque `plate_number` est unique. Le prix par jour et la caution sont des entiers en centimes, et ils doivent être supérieurs ou égaux à 0. La transmission, le carburant et le statut ont aussi une liste de valeurs permises. Les champs techniques peuvent être vides, pour garder les anciens produits migrés dont on ne connaît pas les détails. Mais les formulaires de création les vérifient. Il n'y a pas de stock : l'état de la voiture est dans `status` (`disponible`, `maintenance`, `hors_service`). Le schéma Mermaid est dans `README.md`.

---

## Étape 2 : Commandes et lignes de commande

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `"order"` et `order_line` ajoutées au schéma | [x] | 2026-12-08 | 4284 |
| Création d'une réservation avec plusieurs lignes | [x] | 2026-12-08 | À confirmer (jusqu'à 3 voitures différentes, options par voiture, page de confirmation avec une référence) |
| Prix unitaire copié dans la ligne (`unit_price_cents`) | [x] | 2026-12-08 | 4251 |
| Total calculé selon la durée, le tarif journalier et les options | [x] | 2026-12-08 | À confirmer (déclencheurs SQL, test sur trois jours avec options) |
| Disponibilité vérifiée dans la transaction avant insertion | [x] | 2026-12-08 | À confirmer (chaque voiture est vérifiée avec `BEGIN IMMEDIATE`, un chevauchement est refusé par un test) |
| Dates passées et durée nulle ou négative refusées | [x] | 2026-12-08 | À confirmer (test avec une date passée) |
| Fiche client créée à l'inscription et réservation liée au compte | [x] | 2026-12-08 | À confirmer (si un `customer_id` est envoyé par un utilisateur, il est ignoré) |
| Statuts (`en_attente`, `confirmee`, `en_cours`, `terminee`, `annulee`) et validation | [x] | 2026-12-08 | 4251 |
| Liste et détail d'une réservation avec le client et les lignes | [x] | 2026-12-08 | 4251 |
| Un utilisateur ne consulte que ses propres réservations | [x] | 2026-12-08 | 4251 |
| Décision (confirmation/refus) et clôture d'une réservation | [x] | 2026-12-09 | À confirmer (routes protégées par permission) |

**Explication en 3 lignes : comment le total d'une commande est calculé et pourquoi le prix unitaire est copié :**

Le total est : prix par jour de chaque ligne × nombre de jours, plus les options (par jour ou forfait). Des déclencheurs SQL refont le calcul quand les dates ou les options changent. On copie le prix dans `order_line` pour que le tarif de la réservation ne change pas si le prix de la voiture change plus tard.

**Test réalisé pour vérifier la règle des droits (exemple : un utilisateur ouvre la commande d'un autre) et résultat :**

`tests/records_test.php` vérifie plusieurs choses : un utilisateur ne voit pas les réservations d'un autre, un chevauchement de dates est refusé, une même voiture deux fois est refusée, une date passée est refusée, le total sur trois jours est bon, et un `customer_id` falsifié est ignoré. Il faut relancer `composer test:records` et noter le résultat. On n'a pas essayé le parcours à la main dans le navigateur.

---

## Étape 3 : Tri, recherche et filtres

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tri par colonne sur l'ensemble des données (côté serveur) | [x] | 2026-12-09 | À confirmer (liste des clients, des véhicules et des réservations) |
| Recherche textuelle avec délai de déclenchement | [ ] | — | Pas de délai. La recherche part avec un bouton, pas à chaque lettre. |
| Filtres (statut, date, catégorie) | [x] | 2026-12-09 | À confirmer (catégorie et dates dans le catalogue, statut et dates « Du / Au » dans la liste des réservations) |
| Paramètres de tri, de recherche et de filtre conservés dans l'adresse | [x] | 2026-12-09 | À confirmer (les paramètres passent en GET) |
| Message clair quand aucun résultat ne correspond | [x] | 2026-12-08 | À confirmer |

**Explication en 3 lignes : chemin d'un filtre depuis la page jusqu'à la requête SQL :**

La page envoie les choix dans l'adresse (`q`, `sort`, `direction`, `category`, `status`, `from`, `to`). Le contrôleur les passe à `RecordService`, puis `RecordRepository` écrit la requête SQL avec des paramètres préparés. Le tri est vérifié avec une liste de colonnes permises, pour éviter qu'on injecte n'importe quoi.

**Test avec un grand nombre de lignes (nombre utilisé, temps constaté) :** pas de test avec beaucoup de lignes, donc pas de temps mesuré. Le dépôt limite chaque page à 100 enregistrements.

---

## Étape 4 : Formulaires complets

- [ ] Message d'erreur affiché près du champ concerné (fait pour la réservation ; à vérifier pour les autres formulaires)
- [ ] Saisie conservée après une erreur pour les champs non sensibles (fait pour la réservation ; à vérifier pour les autres formulaires)
- [ ] Protection contre le double envoi (le bouton se bloque seulement sur le formulaire de réservation ; le jeton CSRF ne protège pas d'un double clic)
- [x] Validation côté serveur au moins aussi stricte que côté client
- [x] Règles de validation des principaux formulaires consignées ci-dessous

| Formulaire | Règles de validation | Message d'erreur affiché |
|---|---|---|
| Inscription | Nom, e-mail valide, mot de passe de 12 à 128 caractères, confirmation identique, e-mail unique | Un message général si les données sont mauvaises ou si l'adresse est déjà prise |
| Connexion | Identifiants vérifiés avec le hash, limite de tentatives par compte et par IP, nouvelle session | « Identifiants incorrects » ou message de limite |
| Mot de passe oublié | E-mail valide, protégé par CSRF, nombre de demandes limité, réponse neutre, approbation par l'administrateur | Message neutre. L'envoi réel dépend du SMTP. |
| Réinitialisation par lien | Jeton valide et pas expiré, e-mail du compte identique, mot de passe de 12 à 128 caractères, confirmation identique | Erreur d'e-mail, de confirmation, de longueur ou de jeton |
| Véhicule (création et modification) | Catégorie qui existe, marque, modèle et plaque obligatoires, année, places, transmission, carburant, portes, bagages et climatisation vérifiés, prix et caution positifs ou nuls, plaque unique | Erreurs affichées au-dessus ou près du champ |
| Réservation | Départ aujourd'hui ou plus tard, retour après le départ, lieux obligatoires, jusqu'à 3 voitures différentes, options GPS (5 €/jour), conducteur supplémentaire (10 € forfait), chauffeur (50 €/jour), disponibilité vérifiée dans une transaction. Le client connecté est imposé par le serveur. | Erreurs près des champs, saisie gardée, résumé (jours, prix par jour, options, total, caution), bouton bloqué pendant l'envoi, référence affichée à la confirmation |

---

## Étape 5 : Suppression logique et suppression définitive

- [x] Champ `supprime_le` présent sur les entités concernées (`customer`, `product`, `"order"`)
- [x] La suppression normale remplit `supprime_le` au lieu d'effacer la ligne
- [x] Les listes et les recherches ignorent les lignes supprimées
- [x] Suppression définitive réservée à l'administrateur
- [x] Règle appliquée aux données liées documentée

**Règle choisie pour les données liées et justification :**

La suppression logique garde la ligne et ses liens, donc on peut la restaurer. Il y a des routes de suppression, de restauration et de corbeille, protégées par permission. Les clés étrangères en `RESTRICT` empêchent d'effacer pour de bon un client ou une voiture encore utilisés. Effacer une réservation pour de bon efface aussi ses lignes (`CASCADE`). Une option de location ne peut pas être effacée si elle est utilisée (`RESTRICT`). Le lien d'option suit sa ligne (`CASCADE`). La purge est dans la corbeille, avec la permission `purge_trash`, et elle est écrite dans `audit_log`.

---

## Étape 6 : Tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Commandes du jour (calcul dans le dépôt et tableau de bord routé) | [x] | 2026-12-08 | 4251 |
| Chiffre d'affaires (basé sur `total_cents`) | [x] | 2026-12-08 | 4251 |
| Commandes en attente | [x] | 2026-12-08 | 4284 |
| Choix de la période | [x] | 2026-12-09 | À confirmer (7 jours, 30 jours ou le mois) |
| Graphique d'évolution adapté à la donnée | [x] | 2026-12-08 | 4284 |
| Totaux identiques à ceux des listes, vérifiés de bout en bout | [x] | 2026-12-09 | À confirmer (`tests/dashboard_routes_test.php` compare les chiffres avec la liste filtrée) |

**Type de graphique choisi et justification :** barres horizontales, pour comparer le chiffre d'affaires de chaque jour. La page `/dashboard` est protégée par la permission `view_dashboard`. Chaque chiffre est un lien vers `/commandes` avec les mêmes filtres, donc le tableau de bord et la liste utilisent la même règle de calcul.

**Requête SQL principale du tableau de bord (à coller) :**

```sql
SELECT COUNT(*) AS order_count,
       COALESCE(SUM(CASE WHEN date(o.ordered_at) = date('now') THEN 1 ELSE 0 END), 0) AS today_count,
       COALESCE(SUM(CASE WHEN o.status = 'en_attente' THEN 1 ELSE 0 END), 0) AS pending_count,
       COALESCE(SUM(CASE WHEN o.status <> 'annulee' THEN o.total_cents ELSE 0 END), 0) AS revenue_cents
FROM "order" o
JOIN customer c ON c.id = o.customer_id
WHERE o.supprime_le IS NULL
  AND c.supprime_le IS NULL;
```

---

## Étape 7 : Profil et paramètres

- [x] Modification du nom et demande/confirmation de changement d'e-mail (routes en place ; l'envoi réel dépend du SMTP)
- [x] Changement de mot de passe avec saisie de l'ancien (routes en place)
- [x] Aucun champ « rôle » accepté dans une requête de profil
- [x] Test réalisé pour vérifier que le rôle ne peut pas être modifié depuis le profil

**Résultat du test :** `tests/profile_test.php` envoie un faux champ `role`. `ProfileService` répond `invalid_fields` et le rôle administrateur reste le même. À relancer avec `composer test:profile` pour noter le résultat.

---

## Étape 8 : Navigation et retours à l'utilisateur

- [ ] Fil d'Ariane sur les écrans de détail et de formulaire (aucun fil d'Ariane trouvé dans les vues)
- [ ] Retour arrière et rafraîchissement sans perte de contexte (pas de test dans le navigateur)
- [x] Message de succès et d'erreur pour les actions d'authentification accessibles
- [x] Retour visuel via messages de succès/erreur ; pas d'indicateur de chargement (sauf le bouton « Envoi en cours… » de la réservation)
- [x] État « liste vide » avec une consigne sur le catalogue
- [x] Aucune trace technique affichée par la page d'erreur générique
- [x] Messages accompagnés d'un texte, pas seulement de la couleur

**Écrans testés avec le bouton « retour » du navigateur et le rafraîchissement :** aucun test noté. Les pages de gestion, la corbeille, le tableau de bord, le profil et l'administration des comptes sont protégées par permissions et ont des tests de routes dans `tests/`.

---

## Étape 9 : Design finalisé

- [ ] Charte d'une page (logo, couleur principale, couleur d'accent, ton des messages)
- [x] Composants cohérents (Bootstrap, cartes, formulaires, tableaux et alertes)
- [ ] Contraste du texte vérifié avec un outil (valeur mesurée : pas mesurée)
- [ ] Affichage correct sur téléphone (Bootstrap et la balise `viewport` sont là, mais on n'a pas testé)
- [ ] Parcours « prendre une commande » testé auprès d'au moins une personne extérieure au binôme

**Remarques de la personne qui a testé et corrections apportées :**

Personne en dehors du binôme n'a testé l'application. On n'a donc pas de remarque de testeur. À faire.

---

## Étape 10 : Jalon final et démonstration

- [ ] Dépôt Git propre, avec un historique de commits lisible (des fichiers ne sont pas commités et certains messages sont trop courts)
- [x] `README` à jour (installation, lancement, comptes de démonstration)
- [x] `database/schema.sql` et `database/seed.php` à jour
- [ ] Maquettes et charte ajoutées au dépôt
- [ ] Note de recherche complète, sources incluses

**Scénario de démonstration réalisé sans erreur :**

- [ ] S'inscrire, puis se connecter (tests automatiques écrits ; scénario à la main pas encore fait)
- [ ] Créer un client avec une erreur volontaire dans le formulaire, puis la corriger
- [ ] Créer une commande de deux lignes pour ce client
- [ ] Filtrer et trier la liste des commandes, puis ouvrir le détail de l'une d'elles
- [ ] Tenter une action interdite avec un compte utilisateur et obtenir un refus clair
- [ ] Supprimer un élément avec confirmation et vérifier le comportement des données liées
- [ ] Consulter le tableau de bord et vérifier la cohérence des totaux avec les listes
- [ ] Changer son mot de passe en saisissant l'ancien

**Adresse du dernier commit :** https://github.com/eraina47/Vroum/commit/391e6dbc846e14fad07d98a5de826b31e935bfbb (dernier commit local ; à vérifier après le `push`)

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| Authentification et visite publique | Copilot | Limiter le parcours aux comptes, à la connexion, au mot de passe oublié avec approbation de l'administrateur et au catalogue public en lecture seule | Tests d'authentification, d'autorisation et de réinitialisation ; pages publiques ; redirection de l'admin vers la connexion | Routes publiques d'un côté, routes de gestion protégées par permission de l'autre |
| Modèle de location et migration | ChatGPT | Adapter le schéma SQLite et la migration aux voitures, aux options et aux dates de réservation | `composer test:schema-migration`, tests de données, vérification des clés étrangères | Migration corrigée, règles de conversion écrites, champs incomplets des anciennes données gardés et signalés |
| Recherche et fiche véhicule | ChatGPT | Mettre la recherche par nom sur l'accueil et faire une fiche `/voitures/{id}` avec disponibilité et réservation | Tests du catalogue et de la fiche, pages en 200 et en 404 | Recherche reliée aux fiches, requêtes groupées, vérification des informations sensibles |
| Création de réservation | Copilot | Vérifier les disponibilités dans une transaction, calculer le prix avec la durée et les options, lier le client au compte, afficher une confirmation | `composer test:records`, `test:auth`, `test:schema-migration` | Tarifs d'options et déclencheurs testés. Parcours dans le navigateur pas vérifié. |
| Gestion des véhicules par rôle | Copilot | Cacher la gestion des véhicules aux clients et garder la création pour les gestionnaires et les administrateurs | Tests d'autorisation, du catalogue et des réservations | Accès `/produits` protégé par rôle, catalogue de location gardé pour les clients |

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

Une première version de la migration SQLite plantait quand elle reconstruisait les tables. Les déclencheurs de `order_line` parlaient encore de l'ancienne table `order`. On l'a vu grâce à l'erreur de migration et au test de schéma. On a corrigé la migration pour retirer ces déclencheurs pendant la reconstruction. Ensuite le schéma les recrée. Depuis, les tests de migration passent.

**Une notion comprise grâce à l'IA et expliquée ici avec les mots du binôme :**

Dans SQLite, pour changer les contraintes d'une table, il faut parfois la reconstruire. Il faut garder les données, s'occuper des clés étrangères et des déclencheurs dans le bon ordre, puis vérifier avec `PRAGMA foreign_key_check`. Chaque membre doit pouvoir l'expliquer avec ses propres mots.

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-08 | Non notée | Modèle voiture, recherche d'accueil, fiche détaillée, création de réservation avec contrôle des disponibilités, options, fiche client automatique, confirmation, gestion de la flotte, tests | Essayer les parcours à la main, vérifier les droits, maquettes, note de recherche, SMTP | SMTP pas configuré. Les anciens comptes sans fiche client sont à vérifier. |
| 2026-12-09 | Non notée | Modification des véhicules et des réservations, corbeille, décision et clôture des réservations, tableau de bord, profil, gestion des comptes, tests des routes | Fil d'Ariane, test sur téléphone, test avec une personne extérieure | Rien de noté |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 4251) | Connexion pour les 4 rôles (admin, gestionnaire, visiteur, client), mot de passe oublié, changement de mot de passe, réservation |
| Membre 2 (ETU 4284) | Barre de recherche, page d'accueil, fiche véhicule |

---

## Bilan du binôme

**Points réussis :** l'inscription, la connexion et la réinitialisation ont des tests automatiques. La recherche par nom est sur l'accueil. La fiche d'une voiture montre ses caractéristiques, ses prix, ses options, ses dates déjà réservées et des voitures proches, sans montrer la plaque ni les infos d'un client. La gestion de la flotte est séparée du catalogue : seuls les gestionnaires et les administrateurs voient la liste et le formulaire de création, et les clients peuvent toujours louer. Une réservation vérifie les dates et les disponibilités dans une transaction, calcule le prix, lie le client à son compte et affiche une référence. Le tableau de bord donne les mêmes totaux que la liste.

**Difficultés principales du projet :** la migration SQLite devait garder les déclencheurs et les liens. Il manque les tests à la main, le test avec une personne extérieure, la mesure du contraste, les maquettes et la note de recherche. Il faut vérifier que les anciens comptes ont une fiche client. L'envoi des e-mails demande un serveur SMTP réglé.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** une requête va de la route au contrôleur, puis au service, puis au dépôt SQL. Les formulaires envoient des données que le serveur vérifie. À reformuler par chaque membre avec ses propres mots.

**Points à reprendre avec l'enseignant :** demander à partir de quand une étape compte comme finie quand elle marche dans le code mais n'a pas été essayée à la main. Faire valider les règles de conversion des anciennes réservations et le prix des options.
