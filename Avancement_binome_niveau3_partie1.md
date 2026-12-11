# Suivi d'avancement du binôme : niveau 3, partie 1 (sécurité du compte et traçabilité)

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

## Prérequis : niveau 2 validé

- [x] Produits, commandes et lignes de commande fonctionnent, avec le total recalculé
- [x] Tri, recherche et filtres fonctionnent côté serveur
- [x] La suppression logique (`deleted_at`) fonctionne (chez nous la colonne s'appelle `supprime_le`)
- [x] Le tableau de bord, le profil et les retours à l'utilisateur sont en place
- [x] Le `README` et les scripts `schema.sql` et `seed.sql` sont à jour

**Points du niveau 2 encore fragiles à corriger avant de continuer :** il n'y a pas de fil d'Ariane, pas de maquettes dans le dépôt et pas de note de recherche. La recherche ne se lance pas à chaque lettre (il faut cliquer sur le bouton), donc on n'a pas mis de délai. Le bouton d'envoi se bloque seulement sur le formulaire de réservation. Aucun test manuel dans le navigateur n'est noté, et personne en dehors du binôme n'a testé l'application.

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Mot de passe oublié | Terminé | 2026-12-08 |
| 2 | Vérification de l'adresse e-mail | En cours | … |
| 3 | Journal des actions sensibles | En cours | … |
| 4 | Historique des changements de statut des commandes | Terminé | 2026-12-11 |
| 5 | Tests de sécurité de la partie 1 | En cours | … |
| 6 | Jalon de la partie 1 | En cours | … |

---

## Étape 1 : Mot de passe oublié

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Page de demande de réinitialisation | [x] | 2026-12-08 |  4251 |
| Jeton aléatoire stocké avec une date d'expiration | [x] | 2026-12-08 |  4251 |
| Lien de réinitialisation envoyé (envoi réel ou simulé) | [x] | 2026-12-08 | 4251 |
| Page de saisie du nouveau mot de passe | [x] | 2026-12-08 |  4284 |
| Jeton à usage unique, invalidé après emploi | [x] | 2026-12-08 |  4284 |
| Message identique que le compte existe ou non | [x] | 2026-12-08 |  4284 |
| Limite du nombre de demandes par adresse ou par période | [x] | 2026-12-08 |  (4251) |

**Choix à justifier :**

- Durée de validité du jeton et raison de ce choix : 60 minutes. C'est assez long pour ouvrir son e-mail, et assez court pour qu'un vieux lien ne serve plus à personne.
- Jeton stocké en clair ou haché, avec la raison : haché (SHA-256). Dans la base on garde seulement l'empreinte. Si quelqu'un vole la base, il ne peut pas reconstruire le lien.
- Envoi réel d'e-mail ou envoi simulé (fichier de log, outil de test) : envoi réel avec PHPMailer et un serveur SMTP réglé dans `.env`. Il n'y a pas de mode simulé. On n'a pas encore testé avec un vrai serveur SMTP. Chez nous, l'administrateur doit d'abord approuver la demande, puis le lien part.

**Explication en 3 lignes : pourquoi le jeton doit expirer et ne servir qu'une fois :**

Si le jeton n'expirait jamais, un vieux e-mail resterait dangereux pour toujours. Si on pouvait l'utiliser plusieurs fois, quelqu'un qui retrouve le lien pourrait changer le mot de passe encore une fois. Donc le jeton expire après 60 minutes et il est effacé dès qu'il a servi.

---

## Étape 2 : Vérification de l'adresse e-mail

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Champ de suivi de la vérification (par exemple `email_verified_at`) | [ ] | … | … |
| Lien de vérification envoyé à l'inscription | [ ] | … | … |
| Renvoi possible du lien | [ ] | … | … |
| Accès limité tant que l'adresse n'est pas vérifiée | [ ] | … | … |
| Changement d'adresse : nouvelle adresse vérifiée avant remplacement | [x] | 2026-12-09 | 4284 |
| Ancienne adresse conservée jusqu'à la confirmation | [x] | 2026-12-09 |4284 |

**Règle retenue pour l'accès avant vérification (fonctions bloquées ou non) et justification :**

Pas encore de règle, car la vérification à l'inscription n'est pas faite. Pour l'instant, un nouveau compte est actif tout de suite, sans vérifier l'adresse. Ce qui marche déjà : quand on change d'adresse dans le profil, il faut le mot de passe actuel. La nouvelle adresse reste en attente (`pending_email`) et l'ancienne reste active. Un lien valable 30 minutes sert à confirmer.

---

## Étape 3 : Journal des actions sensibles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Table `AuditLog` ajoutée au schéma | [x] | 2026-12-09 | 4284 |
| Connexions échouées enregistrées | [ ] | … | … |
| Suppressions (logiques et définitives) enregistrées | [ ] | … | Seule la suppression définitive (purge) est enregistrée |
| Changements de rôle enregistrés | [ ] | … | … |
| Ecran `/admin/journal` reserve a l'administrateur | [ ] | ... | Verification par le test de routes a relancer. |
| Liste paginée avec filtre par action, utilisateur et date | [ ] | … | … |
| Aucune donnée sensible écrite dans le journal (mots de passe, jetons) | [x] | 2026-12-09 | 4251 |

**Liste des actions journalisées et justification de chacune :**

| Action | Raison de la journaliser |
|---|---|
| `purge` (suppression définitive depuis la corbeille) | On ne peut pas revenir en arrière, donc on veut savoir qui l'a fait et quand. |
| À ajouter : connexion échouée | Pour repérer quelqu'un qui essaie plusieurs mots de passe. |
| À ajouter : suppression logique | Pour savoir qui a mis un élément à la corbeille. |
| À ajouter : changement de rôle | Donner plus de droits à un compte est très sensible. |

---

## Étape 4 : Historique des changements de statut des commandes

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Table d'historique (commande, ancien statut, nouveau statut, utilisateur, date) | [x] | 2026-12-11 | … |
| Enregistrement automatique à chaque changement de statut | [x] | 2026-12-11 | … |
| Affichage chronologique dans le détail d'une commande | [x] | 2026-12-11 | … |
| Transitions de statut autorisées définies et contrôlées côté serveur | [x] | 2026-12-11 | … |

**Transitions autorisées :**

| Statut de départ | Statuts possibles ensuite | Rôle autorisé |
|---|---|---|
| `en_attente` | `confirmee` | gestionnaire, administrateur |
| `en_attente` | `annulee` | gestionnaire, administrateur ; client (sa propre réservation) |
| `confirmee` | `en_cours`, `annulee` | gestionnaire, administrateur |
| `en_cours` | `terminee` | gestionnaire, administrateur |
| `terminee` | aucun (état final) | — |
| `annulee` | aucun (état final) | — |

Tous les changements passent par `RecordService::changeOrderStatus()` : la transition et le rôle sont vérifiés, puis le statut et l'historique sont écrits dans la même transaction. Une transition interdite est refusée (422 sur le formulaire, message sur les boutons), un rôle non autorisé reçoit 403.

---

## Étape 5 : Tests de sécurité de la partie 1

| Test | Résultat attendu | Résultat constaté |
|---|---|---|
<<<<<<< HEAD
| Jeton de reinitialisation expire | Refuse avec un message clair | PASS: tests/password_reset_test.php (code 0); jeton expire refuse (410). |
| Jeton de reinitialisation deja utilise | Refuse | PASS: tests/password_reset_test.php (code 0); seconde utilisation refusee. |
| Demande de reinitialisation pour une adresse inconnue | Meme message que pour une adresse connue | PASS: tests/password_reset_test.php (code 0); reponse neutre pour les deux cas. |
| Plusieurs demandes rapprochees | Limite appliquee | PASS: tests/password_reset_test.php (code 0); blocage apres 5 demandes pendant 15 minutes. |
| Acces au journal avec un compte non administrateur | Refus (403) | NON EXECUTE: audit_log_routes_test.php echoue au demarrage de session; C:\xampp\tmp est inaccessible (Permission denied), donc le code HTTP n'a pas ete constate. |
| Changement de statut non autorise par un utilisateur | Refus | NON EXECUTE: orders_products_edit_routes_test.php echoue a la premiere requete anonyme avant le scenario. |
=======
| Jeton de réinitialisation expiré | Refusé avec un message clair | Test écrit dans `tests/password_reset_test.php`. La page répond « Ce lien a expiré » (code 410). À relancer avec `composer test:password-reset` et à noter ici. |
| Jeton de réinitialisation déjà utilisé | Refusé | Même test : le deuxième essai donne `invalid_token` et le jeton est effacé. À relancer. |
| Demande de réinitialisation pour une adresse inconnue | Même message que pour une adresse connue | Même test : la réponse est `request_processed` dans les deux cas. À relancer. |
| Plusieurs demandes rapprochées | Limite appliquée | Même test : après 5 demandes pour le même compte et la même IP, on est bloqué 15 minutes. La réponse reste la même. À relancer. |
| Accès au journal avec un compte non administrateur | Refus (403) | Pas possible à tester : la page `/admin/journal` n'existe pas encore. |
| Changement de statut non autorisé par un utilisateur | Refus | `composer test:order-status` : le client reçoit 403 et rien n'est écrit. À relancer sur notre machine. |
>>>>>>> fc9c2b537d5744307aae158242b0368850c5212e

**Execution complete de tests/ (2026-12-11):** 13 fichiers passent sur 23; 10 echouent. Causes constatees: sessions PHP (C:\xampp\tmp inaccessible), assertions catalogue/navigation/e-mail, et routes clients/edition/corbeille qui echouent avant les scenarios. dashboard_test.php est retire car dashboard_routes_test.php couvre les periodes, roles et indicateurs via HTTP.

---

## Étape 6 : Jalon de la partie 1

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [x] `README` à jour (installation, lancement, comptes de démonstration, méthode d'envoi des e-mails)
- [x] `schema.sql` et `seed.sql` à jour
- [ ] Les trois fonctions (mot de passe oublié, vérification de l'e-mail, journal) présentables en démonstration

Pourquoi les cases du dépôt et de la démonstration ne sont pas cochées : certains messages de commit sont trop courts (« Client », « Corriger gestion »), des fichiers ne sont pas encore commités, et le dernier commit local est différent de celui de GitHub. Pour la démonstration, seul le mot de passe oublié est prêt.

**Adresse du dernier commit :** https://github.com/eraina47/Vroum/commit/391e6dbc846e14fad07d98a5de826b31e935bfbb (dernier commit local ; à vérifier après le `push`)

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| 1 (mot de passe oublié) | Copilot | Faire le mot de passe oublié avec approbation de l'administrateur | `composer test:password-reset`, `composer test:auth` | Routes publiques d'un côté, routes protégées par permission de l'autre |


**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**



---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 2026-12-08 | Non notée | Mot de passe oublié (page, jeton haché, expiration, limite), message identique | Tester avec un vrai serveur SMTP | SMTP pas configuré |
| 2026-12-09 | Non notee | Changement d'adresse e-mail avec lien, table `audit_log`, purge enregistree, gestion des comptes | Verification e-mail a l'inscription, journal complet et ecran `/admin/journal`, historique des statuts | Rien de note |

---

## Répartition du travail pour la partie 1

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | Mot de passe oublié, changement de mot de passe, connexion,corbeille, gestion des comptes ,recherche|
| Membre 2 (ETU 2) | bouton disponible et indisponible, reserver, tableau de bord, liste,tri,filtre|

---

## Bilan de la partie 1

**Points réussis :** le mot de passe oublié marche en entier : jeton aléatoire, haché, 60 minutes, un seul usage, message neutre et limite de demandes. Le changement d'adresse e-mail se confirme par un lien. La table `audit_log` existe et la purge y est écrite.

**Difficultés principales :** il reste beaucoup à faire : vérification de l'e-mail à l'inscription, journal complet avec son écran, historique des statuts. Le formulaire de modification accepte encore tous les statuts. On n'a pas testé l'envoi avec un vrai serveur SMTP.

**Notion de sécurité mieux comprise après cette partie, expliquée avec les mots du binôme :** on ne garde jamais un jeton en clair. On garde son empreinte. Un lien secret doit expirer et ne marcher qu'une fois. Un message identique, que le compte existe ou non, empêche de deviner qui a un compte. À reformuler par chaque membre avec ses propres mots.

**Points à reprendre avec l'enseignant :** demander si une vérification d'e-mail faite seulement au changement d'adresse suffit. Demander aussi si les tests doivent être relancés devant lui.
