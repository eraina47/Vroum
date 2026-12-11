# Suivi d'avancement du binôme : niveau 3, partie 2 (confort et robustesse)

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.
> L'usage de l'IA est autorisé. Chaque usage se déclare dans la section « Usage de l'IA » et chaque code généré doit être compris, testé et expliqué par les deux membres.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (nom, prénom) | … |
| ETU 1 (numéro étudiant du membre 1) | … |
| Membre 2 (nom, prénom) | … |
| ETU 2 (numéro étudiant du membre 2) | … |
| Contexte choisi (gargote, papeterie, autre) | … |
| Nom du projet | … |
| Adresse du dépôt Git | … |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Prérequis : niveau 3, partie 1 validée

- [ ] Mot de passe oublié fonctionnel (jeton expirant et à usage unique)
- [ ] Vérification de l'adresse e-mail fonctionnelle
- [ ] Journal des actions sensibles consultable par l'administrateur
- [ ] Historique des changements de statut visible dans le détail d'une commande
- [ ] Les tests de sécurité de la partie 1 sont réussis

**Points de la partie 1 encore fragiles à corriger avant de continuer :** …

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Corbeille et restauration | À faire | … |
| 2 | Alertes du tableau de bord | À faire | … |
| 3 | Préférences de l'utilisateur | À faire | … |
| 4 | Gestion de la perte de connexion | À faire | … |
| 5 | Contrôle qualité final | À faire | … |
| 6 | Jalon final du niveau 3 et démonstration | À faire | … |

---

## Étape 1 : Corbeille et restauration

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Écran de la corbeille (éléments dont `deleted_at` est rempli) | [ ] | … | … |
| Restauration d'un élément | [ ] | … | … |
| Suppression définitive depuis la corbeille, réservée à l'administrateur | [ ] | … | … |
| Restauration et suppression définitive écrites dans le journal | [ ] | … | … |
| Règle appliquée aux données liées lors d'une restauration | [ ] | … | … |

**Règle retenue pour les données liées (exemple : restaurer un client restaure-t-il ses commandes ?) et justification :**

Une restauration ne remet qu'une seule fiche : celle sur laquelle on clique.

- Restaurer un client ou un véhicule ne restaure pas ses réservations. Une réservation placée dans la corbeille y a été mise par un geste précis et reste dans la corbeille jusqu'à ce que quelqu'un la restaure à son tour. (Une réservation qui n'a jamais été supprimée elle-même n'est pas dans la corbeille : elle redevient simplement visible avec son client.)
- Restaurer une réservation est refusée tant que son client ou l'une de ses voitures est encore dans la corbeille. Le message dit quoi restaurer d'abord (« restaurez d’abord le client », « … le véhicule » ou « … le client et le véhicule »). Rien n'est modifié et rien n'est écrit dans le journal.
- La suppression définitive suit la même logique dans l'autre sens : un client ou un véhicule ne peut pas être supprimé définitivement tant que des réservations le référencent (corbeille comprise) ; il faut d'abord purger ces réservations.

Justification : la règle est prévisible (aucun effet de bord caché), elle évite une restauration en chaîne qui ferait réapparaître des réservations que quelqu'un avait volontairement supprimées, et elle empêche d'avoir une réservation visible dont le client ou la voiture reste invisible. Elle est testée de bout en bout dans `tests/trash_routes_test.php` (section « Règle des données liées »).

**Question à trancher et réponse du binôme : faut-il vider la corbeille automatiquement après un certain délai ? Pourquoi ?**

Non, pas de vidage automatique : la suppression définitive reste un geste volontaire de l'administrateur, avec double confirmation.

- Une suppression automatique est irréversible et silencieuse : si le délai est trop court ou si personne ne regarde la corbeille, on perd des données sans l'avoir décidé. La corbeille existe justement pour rattraper une erreur.
- Les données sont liées : un client ou une voiture ne peut pas être supprimé tant que des réservations le référencent (clés étrangères RESTRICT). Un vidage automatique devrait soit échouer au hasard des liens, soit supprimer en cascade des réservations qui servent de pièces de suivi et d'historique.
- Le journal d'audit doit pouvoir expliquer ce qui a disparu ; une tâche planifiée sans utilisateur derrière ne rentre pas dans le modèle actuel (chaque action a un acteur).
- Contre-argument retenu : pour les données personnelles d'un client, on ne doit pas les garder indéfiniment. Réponse du binôme : la corbeille affiche déjà la date de suppression, l'administrateur peut purger à la main ; si le projet grandit, on ajoutera une alerte « éléments dans la corbeille depuis plus de 30 jours » plutôt qu'une suppression automatique.

---

## Étape 2 : Alertes du tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Alerte de stock bas, avec un seuil défini | [ ] | … | … |
| Alerte de commandes en retard | [ ] | … | … |
| Alertes affichées avec un texte et une icône, pas la couleur seule | [ ] | … | … |
| Lien de chaque alerte vers la liste filtrée correspondante | [ ] | … | … |
| Calcul des alertes réalisé côté base de données | [ ] | … | … |

**Définitions retenues :**

- Seuil de stock bas (valeur fixe ou propre à chaque produit) : valeur fixe, N = 2, définie par la constante nommée `RecordRepository::LOW_STOCK_THRESHOLD`. Il n'y a pas de quantité en stock : une voiture a un état (`disponible`, `maintenance`, `hors_service`). Il y a alerte quand une catégorie compte **moins de 2** voitures `disponible` (2 exactement n'est pas une alerte). Les voitures supprimées (`supprime_le`) ne comptent pas, et une catégorie qui n'a aucune voiture n'est pas examinée.
- Critère d'une commande en retard : `return_date` strictement avant aujourd'hui (UTC) **et** statut `en_cours` (la voiture n'est pas rendue). Une réservation terminée, annulée, supprimée, ou dont le client est supprimé, n'est pas comptée ; un retour prévu aujourd'hui n'est pas encore en retard. Le même fragment SQL sert au compteur du tableau de bord et à la liste filtrée `/commandes?retard=1`.

**Requête SQL de l'alerte de stock bas (à coller) :**

```sql
-- Stock bas : une seule requête, GROUP BY category_id (:threshold = LOW_STOCK_THRESHOLD = 2)
SELECT p.category_id,
       cat.name AS category_name,
       SUM(CASE WHEN p.status = 'disponible' THEN 1 ELSE 0 END) AS available_count
FROM product p
JOIN category cat ON cat.id = p.category_id
WHERE p.supprime_le IS NULL
GROUP BY p.category_id, cat.name
HAVING SUM(CASE WHEN p.status = 'disponible' THEN 1 ELSE 0 END) < :threshold
ORDER BY available_count ASC, cat.name COLLATE NOCASE;
```

Lien de chaque alerte : `/produits?status=disponible&category=<category_id>` (la liste des voitures disponibles de la catégorie : son nombre de lignes est le chiffre de l'alerte). Pour les retards : `/commandes?retard=1`.

---

## Étape 3 : Préférences de l'utilisateur

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Table des préférences (par exemple `UserPreference`) ajoutée au schéma | [ ] | … | … |
| Choix de la langue (au moins deux langues pour les libellés principaux) | [ ] | … | … |
| Activation et désactivation des notifications | [ ] | … | … |
| Préférences enregistrées côté serveur | [ ] | … | … |
| Préférences retrouvées après déconnexion puis connexion depuis un autre navigateur | [ ] | … | … |

**Organisation retenue pour les textes traduits (fichiers de langue, tableau, autre) et justification :**

…

---

## Étape 4 : Gestion de la perte de connexion

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Message clair lorsqu'une requête échoue faute de réseau | [ ] | … | … |
| Saisie du formulaire conservée après l'échec | [ ] | … | … |
| Bouton pour réessayer | [ ] | … | … |
| Détection de l'état en ligne ou hors ligne | [ ] | … | … |
| Aucun doublon créé lorsque l'utilisateur réessaie | [ ] | … | … |

**Méthode du test (par exemple coupure du réseau dans les outils du navigateur) et résultat :**

…

**Explication en 3 lignes : pourquoi un nouvel essai peut créer un doublon et comment l'éviter :**

…

---

## Étape 5 : Contrôle qualité final

- [ ] Aucun secret (mot de passe, clé, identifiant de messagerie) dans le dépôt Git
- [ ] Droits vérifiés sur chaque route, y compris les nouvelles (corbeille, journal, préférences)
- [ ] Base SQLite recréée de zéro à partir des scripts, sans erreur
- [ ] Parcours principaux relus par le binôme sur téléphone et sur ordinateur
- [ ] Liste des fonctions non terminées, avec leur état, rédigée dans le `README`
- [ ] (Optionnel) Tests automatisés sur les parcours critiques

**Faiblesses connues du projet, expliquées honnêtement :** …

---

## Étape 6 : Jalon final du niveau 3 et démonstration

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` à jour (installation, lancement, comptes de démonstration)
- [ ] `schema.sql` et `seed.sql` à jour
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

**Adresse du dernier commit : …**

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| … | … | … | … | … |

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

…

**Une notion comprise grâce à l'IA et expliquée ici avec les mots du binôme :**

…

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| … | … | … | … | … |

---

## Répartition du travail pour la partie 2

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | … |
| Membre 2 (ETU 2) | … |

---

## Bilan final du projet

**Points réussis :** …

**Difficultés principales du projet :** …

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** …

**Évolution de la façon de travailler avec l'IA entre le niveau 1 et le niveau 3 :** …

**Points à reprendre avec l'enseignant :** …
