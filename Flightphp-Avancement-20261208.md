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
- [ ] Les clients : liste, détail, création, modification et suppression avec confirmation (services présents, routes non exposées actuellement)
- [x] La base SQLite est créée depuis `database/schema.sql` et les données de démonstration sont générées par `database/seed.php`
- [x] Le `README` permet de lancer le projet

**Points du niveau 1 encore fragiles à corriger avant de continuer :** La version actuelle est volontairement limitée aux écrans d’authentification et au catalogue public en lecture seule. Les routes de gestion des clients, des véhicules et des réservations ne sont pas exposées. La réinitialisation par courriel nécessite une configuration SMTP réelle; cet envoi n’a pas été vérifié avec un fournisseur externe.

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Véhicules et catégories | En cours | — |
| 2 | Réservations et lignes de réservation | En cours | — |
| 3 | Tri, recherche et filtres | En cours | — |
| 4 | Formulaires complets | En cours | — |
| 5 | Suppression logique et suppression définitive | En cours | — |
| 6 | Tableau de bord | En cours | — |
| 7 | Profil et paramètres | En cours | — |
| 8 | Navigation et retours à l'utilisateur | En cours | — |
| 9 | Design finalisé | En cours | — |
| 10 | Jalon final et démonstration | En cours | — |

Les étapes 1 à 7 ont des éléments de schéma, de service ou de test dans le dépôt, mais plusieurs écrans correspondants ne sont pas accessibles par les routes actuelles. Elles ne sont donc pas déclarées terminées de bout en bout.

---

## Étape 1 : Produits et catégories

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `category` et `product` (voiture) ajoutées au schéma | [x] | 2026-12-08 | Attribution ETU à confirmer |
| Liste des véhicules avec leur catégorie | [x] | 2026-12-08 | Attribution ETU à confirmer |
| Détail d'un véhicule | [x] | 2026-12-08 | 4284 |
| Création et modification d'un véhicule | [ ] | — | Routes de gestion non exposées |
| Droits : lecture publique en mode visiteur | [x] | 2026-12-08 | 4284 |

**Choix de modélisation justifiés (clés étrangères, contraintes sur le prix et le stock) :**

`product` représente une voiture et référence `category` par `category_id`. Les six catégories sont limitées par `CHECK`; `plate_number` est unique. `price_per_day` et `deposit_amount` sont des entiers en centimes soumis à `CHECK >= 0`. La transmission, le carburant et le statut ont aussi des valeurs autorisées par `CHECK`. Les champs techniques peuvent être nuls pour conserver les anciens produits migrés dont les caractéristiques sont inconnues; les formulaires de création les valident. Il n'y a pas de champ de stock: l'état est exprimé par `status` (`disponible`, `maintenance`, `hors_service`). La migration et le diagramme Mermaid sont décrits dans `README.md`.

---

## Étape 2 : Commandes et lignes de commande

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `"order"` et `order_line` ajoutées au schéma | [x] | 2026-12-08 | 4284 |
| Création d'une réservation avec plusieurs lignes | [ ] | — | Service présent; pas de parcours HTTP actif |
| Prix unitaire copié dans la ligne (`unit_price_cents`) | [x] | 2026-12-08 | 4251 |
| Total recalculé par les déclencheurs SQL après modification des lignes | [x] | 2026-12-08 | 4251 |
| Statuts (`en_attente`, `confirmee`, `en_cours`, `terminee`, `annulee`) et validation | [x] | 2026-12-08 | 4251 |
| Liste et détail d'une réservation avec le client et les lignes | [ ] | — | Routes de réservation non exposées |
| Un utilisateur ne consulte que ses propres réservations | [x] | 2026-12-08 | 4251 |
| Annulation d'une réservation par le gestionnaire | [ ] | — | Pas de route de gestion active |

**Explication en 3 lignes : comment le total d'une commande est calculé et pourquoi le prix unitaire est copié :**

Le déclencheur SQL recalcule `total_cents` en additionnant `quantity × unit_price_cents` pour les lignes de la réservation. Le prix est copié dans `order_line` afin qu'un changement ultérieur du tarif du véhicule ne modifie pas une réservation historique. À ce stade, le calcul ne multiplie pas encore le tarif par la durée entre `pickup_date` et `return_date` et n'ajoute pas le prix des options.

**Test réalisé pour vérifier la règle des droits (exemple : un utilisateur ouvre la commande d'un autre) et résultat :**

`tests/records_test.php` crée deux utilisateurs; le second ne peut pas récupérer la réservation du premier (`find(...)` retourne `null`). Test automatisé réussi. Les routes HTTP de réservation étant désactivées, le refus n'a pas été démontré dans le navigateur.

---

## Étape 3 : Tri, recherche et filtres

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tri par colonne sur l'ensemble des données (côté serveur) | [ ] | — | Code du dépôt présent; route de gestion non exposée |
| Recherche textuelle avec délai de déclenchement | [ ] | — | Recherche serveur présente; aucun délai côté navigateur |
| Filtres (statut, date, catégorie) | [ ] | — | Code catégorie/statut présent; filtre par date absent et route non exposée |
| Paramètres de tri, de recherche et de filtre conservés dans l'adresse | [ ] | — | Code présent; parcours HTTP de gestion non disponible |
| Message clair quand aucun résultat ne correspond | [ ] | — | Vue de gestion non accessible pour vérification |

**Explication en 3 lignes : chemin d'un filtre depuis la page jusqu'à la requête SQL :**

Le code de formulaire prévoit `q`, `sort`, `direction`, `category` ou `status` en paramètres GET. Le contrôleur transmet `$_GET` à `RecordService`, puis `RecordRepository` valide les valeurs de tri et ajoute des conditions SQL préparées. Les routes de liste de gestion ne sont toutefois pas actives dans `routes.php`; le parcours complet n'est pas vérifiable.

**Test avec un grand nombre de lignes (nombre utilisé, temps constaté) :** Aucun test de charge réalisé; le dépôt ne fournit pas de mesure de temps. La pagination côté dépôt limite les pages à 100 enregistrements.

---

## Étape 4 : Formulaires complets

- [ ] Message d'erreur affiché près du champ concerné (les retours sont principalement des messages généraux)
- [ ] Saisie conservée après une erreur pour les champs non sensibles (non implémentée dans les formulaires vérifiés)
- [ ] Protection contre le double envoi (le jeton CSRF ne garantit pas l'idempotence d'un double clic)
- [x] Validation côté serveur au moins aussi stricte que côté client
- [x] Règles de validation des principaux formulaires consignées ci-dessous

| Formulaire | Règles de validation | Message d'erreur affiché |
|---|---|---|
| Inscription | Nom, e-mail valide, mot de passe de 12 à 128 caractères et confirmation identique; e-mail unique | Message général si les données sont invalides ou l'adresse déjà utilisée |
| Connexion | Identifiants vérifiés par hash; limite de tentatives par compte/IP; session renouvelée | Identifiants incorrects ou message de limitation |
| Mot de passe oublié | E-mail valide; demande protégée par CSRF et limitée; réponse neutre; approbation par admin | Confirmation neutre; l'envoi réel dépend du SMTP |
| Réinitialisation par lien | Jeton valide/non expiré, e-mail du compte concordant, mot de passe de 12 à 128 caractères et confirmation identique | E-mail, confirmation, longueur ou jeton invalide |
| Véhicule (service/formulaire présent, route absente) | Type existant; marque/modèle/plaque obligatoires; année, places, transmission, carburant, portes, bagages et climatisation validés; prix et dépôt positifs ou nuls; plaque unique | Erreur générale de validation affichée au-dessus du formulaire |
| Réservation (service/formulaire présent, route absente) | Client et véhicule existants; date ISO; retour après départ; lieux requis; quantité entière positive | Erreur générale de validation affichée au-dessus du formulaire |

---

## Étape 5 : Suppression logique et suppression définitive

- [x] Champ `supprime_le` présent sur les entités concernées (`customer`, `product`, `"order"`)
- [x] La suppression normale remplit `supprime_le` au lieu d'effacer la ligne
- [x] Les listes et les recherches ignorent les lignes supprimées
- [ ] Suppression définitive réservée à l'administrateur
- [x] Règle appliquée aux données liées documentée

**Règle choisie pour les données liées et justification :**

Les suppressions logiques gardent les enregistrements et les relations restaurables. Les clés étrangères bloquent la suppression physique d'un client encore utilisé ou d'un véhicule dans une ligne (`RESTRICT`); la suppression physique d'une réservation supprimerait ses lignes (`CASCADE`). Une option de location ne peut pas être effacée si elle est référencée (`RESTRICT`), tandis que le lien d'option suit la suppression de sa ligne (`CASCADE`). Aucune route de suppression physique n'est actuellement exposée.

---

## Étape 6 : Tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Commandes du jour (calcul dans le dépôt; écran non routé) | [x] | 2026-12-08 | 4251 |
| Chiffre d'affaires (basé sur `total_cents`) | [x] | 2026-12-08 | 4251 |
| Commandes en attente | [x] | 2026-12-08 | 4284 |
| Choix de la période | [ ] | — | Période fixe de sept jours pour le graphique |
| Graphique d'évolution adapté à la donnée | [x] | 2026-12-08 | 4284 |
| Totaux identiques à ceux des listes, vérifiés de bout en bout | [ ] | — | Comparaison manuelle non réalisée |

**Type de graphique choisi et justification :** Le code de la vue utilise des barres horizontales pour comparer le chiffre d'affaires journalier sur sept jours. La page `/dashboard` n'est pas déclarée dans `routes.php`; le graphique n'est donc pas accessible actuellement.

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

- [ ] Modification du nom et de l'e-mail (service testé, routes de profil non exposées actuellement)
- [ ] Changement de mot de passe avec saisie de l'ancien (service présent, route non exposée actuellement)
- [x] Aucun champ « rôle » accepté dans une requête de profil
- [x] Test réalisé pour vérifier que le rôle ne peut pas être modifié depuis le profil

**Résultat du test :** `tests/profile_test.php` envoie un champ `role` falsifié; `ProfileService` retourne `invalid_fields` et le rôle administrateur stocké reste inchangé. Test automatisé réussi.

---

## Étape 8 : Navigation et retours à l'utilisateur

- [ ] Fil d'Ariane sur les écrans de détail et de formulaire
- [ ] Retour arrière et rafraîchissement sans perte de contexte (pas de test navigateur complet)
- [x] Message de succès et d'erreur pour les actions d'authentification accessibles
- [x] Retour visuel via messages de succès/erreur; aucun indicateur de chargement
- [x] État « liste vide » avec consigne sur le catalogue
- [x] Aucune trace technique affichée par la page d'erreur générique
- [x] Messages accompagnés d'un texte, pas seulement de la couleur

**Écrans testés avec le bouton « retour » du navigateur et le rafraîchissement :** Aucun parcours de retour/rafraîchissement n'a été testé systématiquement. Le contrôle HTTP a reçu une réponse 200 pour `/login`, `/visiter` et le détail d'un véhicule; la file admin redirige une requête sans session vers `/login`. `/clients` et `/produits/new` ne sont pas montées.

---

## Étape 9 : Design finalisé

- [ ] Charte d'une page (logo, couleur principale, couleur d'accent, ton des messages)
- [x] Composants cohérents (Bootstrap, cartes, formulaires, tableaux et alertes)
- [ ] Contraste du texte vérifié avec un outil (valeur mesurée : non mesurée)
- [ ] Affichage correct sur téléphone (responsive prévu par Bootstrap, mais non testé)
- [ ] Parcours « prendre une commande » testé auprès d'au moins une personne extérieure au binôme

**Remarques de la personne qui a testé et corrections apportées :**

Aucun test utilisateur extérieur au binôme n'est consigné. Aucun parcours complet de réservation n'est accessible dans la version actuelle; aucune remarque de testeur n'est donc disponible.

---

## Étape 10 : Jalon final et démonstration

- [ ] Dépôt Git propre, avec un historique de commits lisible (des modifications locales ne sont pas encore commitées)
- [x] `README` à jour (installation, lancement, comptes de démonstration)
- [x] `database/schema.sql` et `database/seed.php` à jour
- [ ] Maquettes et charte ajoutées au dépôt
- [ ] Note de recherche complète, sources incluses

**Scénario de démonstration réalisé sans erreur :**

- [ ] S'inscrire, puis se connecter (tests automatisés réussis; scénario de démonstration manuel non réalisé)
- [ ] Créer un client avec une erreur volontaire dans le formulaire, puis la corriger
- [ ] Créer une commande de deux lignes pour ce client
- [ ] Filtrer et trier la liste des commandes, puis ouvrir le détail de l'une d'elles
- [ ] Tenter une action interdite avec un compte utilisateur et obtenir un refus clair
- [ ] Supprimer un élément avec confirmation et vérifier le comportement des données liées
- [ ] Consulter le tableau de bord et vérifier la cohérence des totaux avec les listes
- [ ] Changer son mot de passe en saisissant l'ancien

**Adresse du dernier commit :** https://github.com/eraina47/Vroum/commit/461b33eb434b63d74f3dbdaa821c02a11477cb58 (dernier commit connu; les modifications locales non commitées ne sont pas incluses)

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| Authentification et visite publique | Copilot (IA conversationnelle) | Limiter le parcours aux comptes, à la connexion, au mot de passe oublié avec approbation admin et au catalogue public en lecture seule | Tests auth/autorisation/réinitialisation; requêtes HTTP des pages publiques et redirection admin vers login | Routes limitées au périmètre demandé; fonctions de gestion laissées dans le code mais non exposées |
| Modèle de location et migration | Copilot (IA conversationnelle) | Adapter le schéma SQLite et la migration aux voitures, options et dates de réservation | `composer test:schema-migration`, tests de données, vérification des clés étrangères; tests réussis | Migration corrigée et règles de conversion documentées; champs incomplets d'anciennes données explicitement conservés ou signalés |
| Rapport d'avancement | Copilot (IA conversationnelle) | Compléter ce rapport à partir du dépôt et des vérifications disponibles | Lecture des routes, services, schéma, migration, tests et contrôle HTTP | Cases laissées non cochées lorsque l'écran, la mesure ou la démonstration n'est pas attesté; contributions et durées non attribuées |

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

Une première version de la migration SQLite échouait lors de la reconstruction des tables, car des déclencheurs liés à `order_line` faisaient encore référence à l'ancienne table `order`. L'erreur de migration et le test de schéma l'ont révélée. La migration a été corrigée pour retirer ces déclencheurs pendant la reconstruction transactionnelle; le schéma les recrée ensuite. Les tests de migration passent depuis cette correction.

**Une notion comprise grâce à l'IA et expliquée ici avec les mots du binôme :**

Une migration SQLite peut devoir reconstruire une table pour changer ses contraintes. Il faut préserver les données, traiter les clés étrangères et les déclencheurs dans le bon ordre, puis vérifier le résultat avec `PRAGMA foreign_key_check`. Cette explication technique doit être reformulée et validée par les deux membres avant remise.

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-08 | Non consignée | Adaptation du modèle voiture, migration et données de démonstration; vérification des tests et complétion de ce rapport | Faire confirmer le périmètre des fonctions de gestion; compléter les tests manuels des parcours actifs; configurer SMTP si l'envoi réel est attendu | Durée et répartition de la séance à confirmer par le binôme; SMTP non configuré |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | Attribution non vérifiable à partir du dépôt; à compléter par le binôme |
| Membre 2 (ETU 2) | Attribution non vérifiable à partir du dépôt; à compléter par le binôme |

---

## Bilan du binôme

**Points réussis :** Les parcours d'inscription, connexion et réinitialisation disposent de tests automatisés réussis. Le catalogue public et son détail répondent correctement. Le schéma de location, les contraintes SQL, les options et la migration sont présents; les tests de migration et les vérifications de clés étrangères passent.

**Difficultés principales du projet :** La migration des tables SQLite devait tenir compte des déclencheurs et des relations existants. La séparation entre le code de gestion conservé et les routes actuellement désactivées rend plusieurs fonctionnalités non accessibles en démonstration. L'envoi réel des courriels dépend d'une configuration SMTP.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** Le dépôt illustre le chemin d'une requête depuis la route et le contrôleur vers le service, puis le dépôt SQL; les formulaires transmettent des données validées côté serveur. Les apprentissages individuels doivent être reformulés par chaque membre du binôme.

**Points à reprendre avec l'enseignant :** Confirmer les critères attendus pour déclarer les étapes complètes lorsque des services et des vues existent mais que leurs routes sont désactivées; valider les règles de conversion des anciennes réservations et le calcul final du tarif selon la durée et les options.
