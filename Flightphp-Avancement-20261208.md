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

**Points du niveau 1 encore fragiles à corriger avant de continuer :** Les routes exposent le catalogue public, la fiche publique d’un véhicule, la gestion de la flotte (liste, détail et création réservées aux gestionnaires et administrateurs), ainsi que la liste, le détail et la création de réservations pour les rôles autorisés. La modification des véhicules, les écrans de gestion des clients, le tableau de bord, les paramètres de profil et plusieurs actions de gestion ne sont pas accessibles par les routes actuelles. La réinitialisation par courriel nécessite une configuration SMTP réelle; cet envoi n’a pas été vérifié avec un fournisseur externe.

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Véhicules et catégories | En cours | — |
| 2 | Réservations et lignes de réservation | En cours | — |
| 3 | Tri, recherche et filtres | En cours | — |
| 4 | Formulaires complets | En cours | — |
| 5 | Suppression logique et suppression définitive | A faire | — |
| 6 | Tableau de bord | En cours | — |
| 7 | Profil et paramètres | En cours | — |
| 8 | Navigation et retours à l'utilisateur | A faire | — |
| 9 | Design finalisé | A faire | — |
| 10 | Jalon final et démonstration | a faire | — |

Les étapes 1 à 7 ont des éléments de schéma, de service ou de test dans le dépôt. Le catalogue et les fiches véhicule sont accessibles publiquement; la gestion des véhicules (liste, détail et création) est réservée aux gestionnaires et administrateurs. La modification des véhicules, les écrans de gestion des clients, le tableau de bord et les paramètres de profil ne sont pas exposés; les étapes concernées restent donc en cours.

---

## Étape 1 : Produits et catégories

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `category` et `product` (voiture) ajoutées au schéma | [x] | 2026-12-08 | 4251 |
| Liste des véhicules avec leur catégorie | [x] | 2026-12-08 | 4251 |
| Détail d'un véhicule (fiche publique `/voitures/{id}`) | [x] | 2026-12-08 | 4284 |
| Création d'un véhicule par un gestionnaire ou administrateur | [x] | 2026-12-08 | Formulaire et route de création protégés par rôle |
| Modification d'un véhicule | [ ] | — | Route de modification non exposée |
| Droits : lecture publique en mode visiteur | [x] | 2026-12-08 | 4284 |

**Choix de modélisation justifiés (clés étrangères, contraintes sur le prix et le stock) :**

`product` représente une voiture et référence `category` par `category_id`. Les six catégories sont limitées par `CHECK`; `plate_number` est unique. `price_per_day` et `deposit_amount` sont des entiers en centimes soumis à `CHECK >= 0`. La transmission, le carburant et le statut ont aussi des valeurs autorisées par `CHECK`. Les champs techniques peuvent être nuls pour conserver les anciens produits migrés dont les caractéristiques sont inconnues; les formulaires de création les valident. Il n'y a pas de champ de stock: l'état est exprimé par `status` (`disponible`, `maintenance`, `hors_service`). La migration et le diagramme Mermaid sont décrits dans `README.md`.

---

## Étape 2 : Commandes et lignes de commande

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `"order"` et `order_line` ajoutées au schéma | [x] | 2026-12-08 | 4284 |
| Création d'une réservation avec plusieurs lignes | [x] | 2026-12-08 | Jusqu'à trois voitures distinctes; formulaire et lien de création routés; options par voiture; confirmation avec référence |
| Prix unitaire copié dans la ligne (`unit_price_cents`) | [x] | 2026-12-08 | 4251 |
| Total calculé selon la durée, le tarif journalier et les options | [x] | 2026-12-08 | Déclencheurs SQL et migration de tarification; test trois jours avec options |
| Disponibilité vérifiée dans la transaction avant insertion | [x] | 2026-12-08 | Chaque voiture contrôlée avec `BEGIN IMMEDIATE`; chevauchement refusé par test |
| Dates passées et durée nulle ou négative refusées | [x] | 2026-12-08 | Validations service et test d'une date passée |
| Fiche client créée à l'inscription et réservation liée au compte | [x] | 2026-12-08 | Création atomique compte/client; `customer_id` soumis ignoré pour le rôle utilisateur |
| Statuts (`en_attente`, `confirmee`, `en_cours`, `terminee`, `annulee`) et validation | [x] | 2026-12-08 | 4251 |
| Liste et détail d'une réservation avec le client et les lignes | [x] | 2026-12-08 | Routes protégées actives; 4251 |
| Un utilisateur ne consulte que ses propres réservations | [x] | 2026-12-08 | 4251 |
| Annulation d'une réservation par le gestionnaire | [ ] | — | Pas de route de modification du statut ou d'annulation |

**Explication en 3 lignes : comment le total d'une commande est calculé et pourquoi le prix unitaire est copié :**

Le total est la somme du prix journalier copié dans chaque ligne multiplié par le nombre de jours, plus les options journalières ou forfaitaires sélectionnées. Des déclencheurs recalculent le montant après un changement de dates ou d'options. Le prix du véhicule est copié dans `order_line` pour préserver le tarif au moment de la réservation.

**Test réalisé pour vérifier la règle des droits (exemple : un utilisateur ouvre la commande d'un autre) et résultat :**

`tests/records_test.php` vérifie l'isolation entre deux utilisateurs, le refus d'un chevauchement et d'une voiture dupliquée, les dates passées, le total sur trois jours et l'ignorance d'un `customer_id` falsifié. Les tests de service passent; les routes restent protégées par authentification et autorisation, mais le parcours n'a pas été vérifié par navigateur.

---

## Étape 3 : Tri, recherche et filtres

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tri par colonne sur l'ensemble des données (côté serveur) | [ ] | — | Tri serveur présent pour le catalogue, les véhicules et les réservations; gestion des clients non routée |
| Recherche textuelle avec délai de déclenchement | [ ] | — | Recherche par nom disponible sur l'accueil et recherche serveur dans les listes; aucun délai côté navigateur |
| Filtres (statut, date, catégorie) | [ ] | — | Catégorie, dates et disponibilité dans le catalogue; statut dans la liste des réservations; pas de filtre de date dans les listes de gestion |
| Paramètres de tri, de recherche et de filtre conservés dans l'adresse | [x] | 2026-12-08 | Paramètres GET du catalogue et des listes; le retour de la fiche conserve la recherche |
| Message clair quand aucun résultat ne correspond | [x] | 2026-12-08 | Catalogue et listes routées affichent un état vide explicite |

**Explication en 3 lignes : chemin d'un filtre depuis la page jusqu'à la requête SQL :**

La barre de l'accueil transmet le nom de voiture dans `q`; les listes transmettent notamment `q`, `sort`, `direction`, `category` ou `status` en paramètres GET. Les contrôleurs transmettent les critères à `RecordService`, puis `RecordRepository` applique des conditions SQL préparées et un tri validé. La recherche et les filtres publics sont accessibles; la gestion des clients n'a pas de route.

**Test avec un grand nombre de lignes (nombre utilisé, temps constaté) :** Aucun test de charge réalisé; le dépôt ne fournit pas de mesure de temps. La pagination côté dépôt limite les pages à 100 enregistrements.

---

## Étape 4 : Formulaires complets

- [ ] Message d'erreur affiché près du champ concerné (fait pour la réservation; à compléter pour les autres formulaires)
- [ ] Saisie conservée après une erreur pour les champs non sensibles (fait pour la réservation; vérification non exhaustive des autres formulaires)
- [ ] Protection contre le double envoi (le jeton CSRF ne garantit pas l'idempotence d'un double clic)
- [x] Validation côté serveur au moins aussi stricte que côté client
- [x] Règles de validation des principaux formulaires consignées ci-dessous

| Formulaire | Règles de validation | Message d'erreur affiché |
|---|---|---|
| Inscription | Nom, e-mail valide, mot de passe de 12 à 128 caractères et confirmation identique; e-mail unique | Message général si les données sont invalides ou l'adresse déjà utilisée |
| Connexion | Identifiants vérifiés par hash; limite de tentatives par compte/IP; session renouvelée | Identifiants incorrects ou message de limitation |
| Mot de passe oublié | E-mail valide; demande protégée par CSRF et limitée; réponse neutre; approbation par admin | Confirmation neutre; l'envoi réel dépend du SMTP |
| Réinitialisation par lien | Jeton valide/non expiré, e-mail du compte concordant, mot de passe de 12 à 128 caractères et confirmation identique | E-mail, confirmation, longueur ou jeton invalide |
| Véhicule (création routée pour les gestionnaires et administrateurs; modification non routée) | Catégorie existante; marque/modèle/plaque obligatoires; année, places, transmission, carburant, portes, bagages et climatisation validés; prix et dépôt positifs ou nuls; plaque unique | Erreurs de validation affichées au-dessus ou près du champ concerné |
| Réservation (formulaire et routes de création actifs pour les rôles autorisés) | Départ aujourd'hui ou ultérieur; retour après départ; lieux requis; jusqu'à trois voitures distinctes; options GPS (5 €/jour), conducteur supplémentaire (10 € forfaitaire) et chauffeur (50 €/jour); contrôle de disponibilité transactionnel. Le client connecté est imposé côté serveur; inscription crée sa fiche client. | Erreurs de validation près des champs; saisie conservée; récapitulatif jours, prix/jour, options, total et caution; bouton désactivé pendant l'envoi. La confirmation affiche la référence. |

---

## Étape 5 : Suppression logique et suppression définitive

- [x] Champ `supprime_le` présent sur les entités concernées (`customer`, `product`, `"order"`)
- [x] La suppression normale remplit `supprime_le` au lieu d'effacer la ligne
- [x] Les listes et les recherches ignorent les lignes supprimées
- [ ] Suppression définitive réservée à l'administrateur
- [x] Règle appliquée aux données liées documentée

**Règle choisie pour les données liées et justification :**

Les suppressions logiques gardent les enregistrements et les relations restaurables; la logique de suppression et de restauration est testée au niveau service, mais aucune route HTTP de corbeille/suppression n'est actuellement exposée. Les clés étrangères bloquent la suppression physique d'un client encore utilisé ou d'un véhicule dans une ligne (`RESTRICT`); la suppression physique d'une réservation supprimerait ses lignes (`CASCADE`). Une option de location ne peut pas être effacée si elle est référencée (`RESTRICT`), tandis que le lien d'option suit la suppression de sa ligne (`CASCADE`). Aucune route de suppression physique n'est exposée.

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

**Type de graphique choisi et justification :** Le code de la vue utilise des barres horizontales pour comparer le chiffre d'affaires journalier sur sept jours. La page `/dashboard` n'est pas déclarée dans `routes.php`; le graphique et les indicateurs calculés ne sont donc pas accessibles actuellement.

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

- [ ] Fil d'Ariane sur les écrans de détail et de formulaire (présent sur la fiche voiture; absent des autres vues de détail et des formulaires)
- [ ] Retour arrière et rafraîchissement sans perte de contexte (pas de test navigateur complet)
- [x] Message de succès et d'erreur pour les actions d'authentification accessibles
- [x] Retour visuel via messages de succès/erreur; aucun indicateur de chargement
- [x] État « liste vide » avec consigne sur le catalogue
- [x] Aucune trace technique affichée par la page d'erreur générique
- [x] Messages accompagnés d'un texte, pas seulement de la couleur

**Écrans testés avec le bouton « retour » du navigateur et le rafraîchissement :** Aucun parcours de retour/rafraîchissement n'a été testé systématiquement. Le contrôle HTTP a reçu une réponse 200 pour `/login`, `/visiter` et `/voitures/1`, et une réponse 404 pour un identifiant véhicule inexistant. La file admin redirige une requête sans session vers `/login`. La gestion des véhicules est maintenant réservée aux gestionnaires et administrateurs; la création est montée sur `/produits/new`. Les routes de gestion `/clients` et de modification des véhicules ne sont pas montées.

---

## Étape 9 : Design finalisé

- [ ] Charte d'une page (logo, couleur principale, couleur d'accent, ton des messages)
- [x] Composants cohérents (Bootstrap, cartes, formulaires, tableaux et alertes)
- [ ] Contraste du texte vérifié avec un outil (valeur mesurée : non mesurée)
- [ ] Affichage correct sur téléphone (responsive prévu par Bootstrap, mais non testé)
- [ ] Parcours « prendre une commande » testé auprès d'au moins une personne extérieure au binôme

**Remarques de la personne qui a testé et corrections apportées :**

Aucun test utilisateur extérieur au binôme n'est consigné. La création de réservation est accessible aux rôles autorisés disposant d'un client associé, mais aucun parcours n'a encore été testé par une personne extérieure; aucune remarque de testeur n'est donc disponible.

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
| Modèle de location et migration | Chat gpt | Adapter le schéma SQLite et la migration aux voitures, options et dates de réservation | `composer test:schema-migration`, tests de données, vérification des clés étrangères; tests réussis | Migration corrigée et règles de conversion documentées; champs incomplets d'anciennes données explicitement conservés ou signalés |
| Recherche et fiche véhicule | Chat Gpt | Ajouter la recherche par nom directement sur l'accueil et une fiche `/voitures/{id}` avec disponibilité et réservation | Tests catalogue et fiche véhicule; tests PHP; contrôle HTTP 200 et 404 | Recherche reliée aux fiches; requêtes groupées, périodes et informations sensibles vérifiées |
| Création de réservation | Copilot (IA conversationnelle) | Vérifier les disponibilités en transaction, calculer le tarif avec durée/options, associer le client au compte et afficher une confirmation | `composer test:records`, `composer test:auth`, `composer test:schema-migration`; tests réussis | Tarifs d'options et déclencheurs testés; parcours navigateur non vérifié |
| Gestion des véhicules par rôle | Copilot (IA conversationnelle) | Masquer la gestion des véhicules aux clients et conserver la création pour les gestionnaires et administrateurs | Tests d'autorisation, du catalogue et des réservations; vérification syntaxique PHP réussis | Accès `/produits` protégé par rôle; formulaire et route de création exposés; catalogue de location client conservé |


**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

Une première version de la migration SQLite échouait lors de la reconstruction des tables, car des déclencheurs liés à `order_line` faisaient encore référence à l'ancienne table `order`. L'erreur de migration et le test de schéma l'ont révélée. La migration a été corrigée pour retirer ces déclencheurs pendant la reconstruction transactionnelle; le schéma les recrée ensuite. Les tests de migration passent depuis cette correction.

**Une notion comprise grâce à l'IA et expliquée ici avec les mots du binôme :**

Une migration SQLite peut devoir reconstruire une table pour changer ses contraintes. Il faut préserver les données, traiter les clés étrangères et les déclencheurs dans le bon ordre, puis vérifier le résultat avec `PRAGMA foreign_key_check`. Cette explication technique doit être reformulée et validée par les deux membres avant remise.

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-08 | Non consignée | Modèle voiture, recherche d'accueil et fiche détaillée; création de réservation avec contrôle transactionnel, options tarifées, fiche client automatique et confirmation; gestion des véhicules réservée aux gestionnaires/admins avec création; tests ciblés réussis | Exposer la modification des véhicules, les écrans de gestion des clients, le tableau de bord et les paramètres; vérifier les parcours manuels; configurer SMTP si l'envoi réel est attendu | Durée et répartition de la séance à confirmer par le binôme; SMTP non configuré; les anciens comptes sans fiche client liée doivent être vérifiés |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU4251) | Connexion entre les 4 utilisateur(admin,gestionnaire,visteur ,clients), mot de passe oublié,changer de mdp, reservation |
| Membre 2 (ETU4284) | Barre de recherche, page d'accueil, page vehicule,  |

---

## Bilan du binôme

**Points réussis :** Les parcours d'inscription, connexion et réinitialisation disposent de tests automatisés réussis. La recherche par nom est directement disponible sur l'accueil; une fiche véhicule publique présente ses caractéristiques, tarifs, options, périodes réservées, voitures similaires et état de réservation, sans exposer de plaque ni d'informations client. La gestion de flotte est séparée du catalogue de location : seuls les gestionnaires et administrateurs accèdent à la liste et au formulaire de création, tandis que les clients peuvent toujours consulter les voitures à louer et réserver. La création de réservation vérifie les dates et disponibilités dans une transaction, calcule le prix sur la durée et les options, lie le client au compte connecté et confirme la référence. Les tests d'inscription, d'autorisation, de réservation, de disponibilité, de catalogue et de migration passent.

**Difficultés principales du projet :** La migration des tables SQLite devait tenir compte des déclencheurs et des relations existants. La modification des véhicules, les fonctions de gestion des clients, le tableau de bord, les paramètres de profil et les actions de suppression ne sont pas toutes accessibles par des routes. Les anciens comptes doivent être vérifiés pour s'assurer qu'une fiche client leur est associée. L'envoi réel des courriels dépend d'une configuration SMTP.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** Le dépôt illustre le chemin d'une requête depuis la route et le contrôleur vers le service, puis le dépôt SQL; les formulaires transmettent des données validées côté serveur. Les apprentissages individuels doivent être reformulés par chaque membre du binôme.

**Points à reprendre avec l'enseignant :** Confirmer les critères attendus pour déclarer les étapes complètes lorsque des services et des vues existent mais que leurs routes sont désactivées; valider les règles de conversion des anciennes réservations et la tarification des options.
