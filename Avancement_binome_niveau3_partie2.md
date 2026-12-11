# Suivi d'avancement du binôme : niveau 3, partie 2 (confort et robustesse)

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

## Prérequis : niveau 3, partie 1 validée

- [x] Mot de passe oublié fonctionnel (jeton expirant et à usage unique)
- [ ] Vérification de l'adresse e-mail fonctionnelle (fonction présente, test de parcours en échec)
- [ ] Journal des actions sensibles consultable par l'administrateur (fonction présente, validation du test de routes à reprendre)
- [x] Historique des changements de statut visible dans le détail d'une commande
- [ ] Les tests de sécurité de la partie 1 sont réussis

**Points de la partie 1 encore fragiles à corriger avant de continuer :** Le parcours de vérification d'e-mail échoue dans la suite complète. Les tests d'accès au journal et de changement de statut n'ont pas tous atteint leur scénario. 

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Corbeille et restauration | Termine | 2026-12-09 |
| 2 | Alertes du tableau de bord | À faire | — |
| 3 | Préférences de l'utilisateur | Terminé  | 2026-12-11 |
| 4 | Gestion de la perte de connexion | En cours | — |
| 5 | Contrôle qualité final | En cours | — |
| 6 | Jalon final du niveau 3 et démonstration | En cours | — |

---

## Étape 1 : Corbeille et restauration

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Écran de la corbeille  | [x] | 2026-12-08 | 4251 |
| Restauration d'un élément | [x] | 2026-12-08 | 4251 |
| Suppression définitive depuis la corbeille, réservée à l'administrateur | [x] | 2026-12-09 | 4251 |
| Restauration et suppression définitive écrites dans le journal | [x] | 2026-12-10 | 4284 |
| Règle appliquée aux données liées lors d'une restauration | [x] | 2026-12-10 | 4284 |

**Règle retenue pour les données liées (exemple : restaurer un client restaure-t-il ses commandes ?) et justification :**

Un client ne peut être restauré que si ses réservations liées ne créent pas de conflit. La restauration est refusée si les données liées ne peuvent pas être remises en état correctement. Cela évite de réactiver des données incohérentes.

**Question à trancher et réponse du binôme : faut-il vider la corbeille automatiquement après un certain délai ? Pourquoi ?**

Nous ne vidons pas automatiquement la corbeille. Une suppression définitive doit être faite volontairement par un administrateur, car elle empêche de récupérer les données.

---

## Étape 2 : Alertes du tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Alerte de stock bas, avec un seuil défini | [ ] | — | — |
| Alerte de commandes en retard | [ ] | — | — |
| Alertes affichées avec un texte et une icône, pas la couleur seule | [ ] | — | — |
| Lien de chaque alerte vers la liste filtrée correspondante | [ ] | — | — |
| Calcul des alertes réalisé côté base de données | [ ] | — | — |

**Définitions retenues :**

- Seuil de stock bas (valeur fixe ou propre à chaque produit) : pas encore défini, car l'alerte n'est pas développée.
- Critère d'une commande en retard : pas encore défini, car l'alerte n'est pas développée.

**Requête SQL de l'alerte de stock bas (à coller) :**

```sql
Non disponible pour le moment : aucune requête d'alerte de stock bas n'est implémentée.
```

---

## Étape 3 : Préférences de l'utilisateur

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Table des préférences (par exemple `UserPreference`) ajoutée au schéma | [x] | 2026-12-11 | 4251 |
| Choix de la langue (au moins deux langues pour les libellés principaux) | [x] | 2026-12-11 | 4284 |
| Activation et désactivation des notifications | [x] | 2026-12-11 | 4284 |
| Préférences enregistrées côté serveur | [x] | 2026-12-11 | 4251 |
| Préférences retrouvées après déconnexion puis connexion depuis un autre navigateur | [x] | 2026-12-11 | 4251 |

**Organisation retenue pour les textes traduits (fichiers de langue, tableau, autre) et justification :**

Les textes sont dans un fichier par langue, `app/lang/fr.php` et `app/lang/en.php`. C'est plus simple à lire et à modifier. Le français sert de langue par défaut.

---

## Étape 4 : Gestion de la perte de connexion

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Message clair lorsqu'une requête échoue faute de réseau | [x] | 2026-12-11 | 4251 |
| Saisie du formulaire conservée après l'échec | [x] | 2026-12-11 | 4251 |
| Bouton pour réessayer | [x] | 2026-12-11 | 4251 |
| Détection de l'état en ligne ou hors ligne | [] |  |  |
| Aucun doublon créé lorsque l'utilisateur réessaie | [x] | 2026-12-11 | 4284 |

**Méthode du test (par exemple coupure du réseau dans les outils du navigateur) et résultat :**

Le test manuel avec DevTools n'a pas encore été fait. Les tests automatisés vérifient qu'une même clé envoyée deux fois ne crée qu'une réservation.

**Explication en 3 lignes : pourquoi un nouvel essai peut créer un doublon et comment l'éviter :**

Après une coupure, le navigateur peut renvoyer les mêmes données une deuxième fois. Le serveur associe un jeton unique au formulaire. Si le jeton revient, il renvoie la réservation déjà créée au lieu d'en ajouter une autre.

---

## Étape 5 : Contrôle qualité final

- [ ] Aucun secret (mot de passe, clé, identifiant de messagerie) dans le dépôt Git : exemples `.env.example` à vérifier par le binôme
- [x] Droits vérifiés sur les routes dans l'audit ; certains tests de parcours restent en échec
- [x] Base SQLite recréée de zéro à partir des scripts, sans erreur
- [ ] Parcours principaux relus par le binôme sur téléphone et sur ordinateur
- [x] Liste des fonctions non terminées, avec leur état, rédigée dans le `README`
- [ ] (Optionnel) Tests automatisés sur les parcours critiques

**Faiblesses connues du projet, expliquées honnêtement :** 7 tests échouent sur 24 dans l'audit. Les alertes du tableau de bord ne sont pas faites. Le test manuel hors ligne et les essais sur téléphone et ordinateur restent à faire. Les maquettes ne sont pas encore dessinées.

---

## Étape 6 : Jalon final du niveau 3 et démonstration

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [x] `README` à jour (installation, lancement, comptes de démonstration)
- [x] `schema.sql` et `seed.sql` à jour
- [ ] Note de recherche complète, sources incluses

**Scénario de démonstration du niveau 3 réalisé sans erreur :**

- [ ] Demander la réinitialisation d'un mot de passe et suivre le lien reçu
- [ ] Vérifier une adresse e-mail à l'inscription
- [ ] Changer le statut d'une commande et consulter son historique
- [ ] Supprimer un élément, le retrouver dans la corbeille, puis le restaurer
- [ ] Montrer une alerte de stock bas et suivre son lien vers la liste filtrée
- [ ] Changer la langue et vérifier qu'elle est conservée après reconnexion
- [ ] Consulter le journal en tant qu'administrateur et y retrouver les actions précédentes
- [ ] Simuler une perte de connexion pendant un envoi de formulaire

**Adresse du dernier commit :** https://github.com/eraina47/Vroum.git
---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| 3 et 4 | Codex | Comment ajouter les préférences utilisateur, la traduction, la reprise réseau et l’anti-doublon après coupure. | Tests `profile_test.php`, `profile_routes_test.php` et `records_test.php` réussis ; . | Code |
| 5 et 6 | Claude | Auditer les secrets, les routes| Migration et seed réussis ; audit de 62 routes ; . | 

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

Une proposition de code peut sembler correcte sans couvrir le parcours réel. Nous avons repéré cela en lançant les tests et en voyant que plusieurs scénarios échouaient avant leurs vérifications. 

**Une notion comprise grâce à l'IA et expliquée ici avec les mots du binôme :**

Une route reçoit une requête, vérifie les droits et les données, puis appelle le service qui modifie la base. Les validations côté serveur restent nécessaires, même si le formulaire du navigateur vérifie déjà les champs.

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 11/12/2026 | Non notée | Préférences et reprise réseau ajoutées ; migration et seed testés ; audit des routes ; suite exécutée (17/24 réussis). | Diagnostiquer les 7 tests en échec, tester le parcours hors ligne, dessiner les maquettes et faire la démonstration. | Vérifier les valeurs de `.env.example` ; durée non notée. |

---

## Répartition du travail pour la partie 2

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | Corbeille, restauration et gestion des véhicules et clients. |
| Membre 2 (ETU 2) | Préférences, traductions, reprise des réservations et migrations associées. |

---

## Bilan final du projet

### Prompts 7 et 8 — Préférences et reprise des réservations
<<<<<<< HEAD
=======

- Les préférences de langue et de notifications sont stockées dans `user_preference`, liée au compte. La langue est relue depuis la base à la connexion ; la valeur historique de `user.locale` est maintenue pour compatibilité avec le projet.
- Les textes réutilisables sont regroupés dans `app/lang/fr.php` et `app/lang/en.php` : un fichier par langue rend les traductions simples à compléter et à relire, avec `fr.php` comme langue de repli lorsqu’une clé manque. `app/lang/bootstrap.php` expose `t('clé')`.
- Le profil valide les valeurs reçues avec CSRF. Les e-mails actuels sont des messages de sécurité (vérification et réinitialisation) et restent envoyés quelle que soit la préférence ; les e-mails non essentiels devront consulter `notifications_enabled` avant envoi.
- Le formulaire de réservation utilise `fetch`, conserve les champs en cas de coupure et propose « Réessayer ». Le jeton créé côté serveur est unique en base ; un nouvel envoi avec ce jeton retourne la réservation déjà créée.
- Vérification manuelle hors ligne : DevTools > Network > Offline, soumettre une réservation, repasser en ligne et cliquer « Réessayer » ; confirmer qu’une seule réservation apparaît.
- Tests automatisés : préférences sauvegardées, rechargées après reconnexion, valeur invalide refusée et clé idempotente empêchant une seconde réservation.

**Points réussis :** …
>>>>>>> 385a54652d080024bf839fbe784878821520b9e5

- Les préférences de langue et de notifications sont stockées dans `user_preference`, liée au compte. La langue est relue depuis la base à la connexion ; la valeur historique de `user.locale` est maintenue pour compatibilité avec le projet.
- Les textes réutilisables sont regroupés dans `app/lang/fr.php` et `app/lang/en.php` : un fichier par langue rend les traductions simples à compléter et à relire, avec `fr.php` comme langue de repli lorsqu’une clé manque. `app/lang/bootstrap.php` expose `t('clé')`.
- Le profil valide les valeurs reçues avec CSRF. Les e-mails actuels sont des messages de sécurité (vérification et réinitialisation) et restent envoyés quelle que soit la préférence ; les e-mails non essentiels devront consulter `notifications_enabled` avant envoi.
- Le formulaire de réservation utilise `fetch`, conserve les champs en cas de coupure et propose « Réessayer ». Le jeton créé côté serveur est unique en base ; un nouvel envoi avec ce jeton retourne la réservation déjà créée.
- Vérification manuelle hors ligne : DevTools > Network > Offline, soumettre une réservation, repasser en ligne et cliquer « Réessayer » ; confirmer qu’une seule réservation apparaît.
- Tests automatisés : préférences sauvegardées, rechargées après reconnexion, valeur invalide refusée et clé idempotente empêchant une seconde réservation.

**Points réussis :** La base a été recréée dans la copie d’audit par migration puis seed. Les tests ciblés des préférences, de la reconnexion, des valeurs invalides et de l’idempotence passent. Les routes sensibles ont une authentification et une permission identifiées.

**Difficultés principales du projet :** La suite complète n’est pas verte (7 échecs sur 24 : catalogue, routes clientes, vérification e-mail, navigation, édition et corbeille). Les alertes de stock bas / retard ne sont pas présentes au tableau de bord. Le parcours hors ligne doit encore être testé manuellement.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** Le navigateur envoie une requête à une route. Le serveur contrôle les données et les droits avant de lire ou modifier la base. Une transaction aide à garder les données cohérentes si une étape échoue.

**Évolution de la façon de travailler avec l'IA entre le niveau 1 et le niveau 3 :** Pour les étapes documentées ici, Codex a servi à préparer du code et des tests, puis à confronter le résultat aux tests et à l’audit. Nous devons aussi relire le code et comprendre les erreurs avant de garder une proposition. Nous ne pouvons pas décrire ici les usages des niveaux précédents, car ils ne sont pas consignés dans ces fichiers.

**Points à reprendre avec l'enseignant :** Les sept tests en échec, les alertes de stock bas et de retard, les valeurs de `.env.example` et les essais manuels. Demander si les fonctions présentes mais dont les tests de parcours échouent peuvent être présentées comme en cours.
