# Note de recherche — sécuriser une réservation lors d’une coupure réseau

> Brouillon de travail à relire et à compléter par le binôme. Les sources ci-dessous sont des références documentaires ; les essais manuels de Vroum ne sont pas réputés réalisés.

## Question de recherche

Comment une application de réservation peut-elle empêcher qu’un renvoi après une coupure réseau crée deux réservations, tout en protégeant ses formulaires contre les requêtes forgées et en informant clairement la personne ?

## Plan proposé

1. Décrire le parcours de réservation et le problème d’une réponse perdue.
2. Présenter les règles HTTP qui expliquent le risque des nouveaux envois `POST`.
3. Présenter les protections des formulaires et les limites du signal en ligne/hors ligne du navigateur.
4. Relier ces recommandations aux choix réalisés dans Vroum (CSRF, clé idempotente, reprise par `fetch`).
5. Décrire les vérifications effectuées, leurs résultats réels et les limites restantes.
6. Conclure avec les améliorations à tester.

## Sources consultées

1. **IETF, RFC 9110 — HTTP Semantics, § 9.2.2, Idempotent Methods.** La spécification explique qu’un client peut répéter une opération idempotente après une perte de réponse, et recommande de ne pas répéter automatiquement une méthode non idempotente sans mécanisme de sûreté. [Lire la RFC 9110](https://datatracker.ietf.org/doc/html/rfc9110#section-9.2.2)
2. **OWASP, Cross-Site Request Forgery Prevention Cheat Sheet.** Cette ressource décrit le risque CSRF lorsque le navigateur joint automatiquement les cookies et recommande des mesures côté application, dont des jetons CSRF pour les requêtes modifiant l’état. [Lire la fiche OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html)
3. **MDN, `Navigator.onLine` et événements `online`/`offline`.** Le navigateur fournit un indicateur utile pour l’interface, mais son état ne garantit pas que le serveur Vroum soit joignable ; le résultat réel de la requête doit aussi être traité. [Lire `Navigator.onLine`](https://developer.mozilla.org/en-US/docs/Web/API/Navigator/onLine) · [Lire l’événement `online`](https://developer.mozilla.org/en-US/docs/Web/API/Window/online_event) · [Lire l’événement `offline`](https://developer.mozilla.org/en-US/docs/Web/API/Window/offline_event)

Consultées le 11 décembre 2026.

## Ce que j’en retiens

- Une requête de création envoyée en `POST` peut avoir été exécutée même si le navigateur n’a pas reçu la réponse. Le simple fait de cliquer une seconde fois ne permet donc pas au serveur de savoir si la demande est nouvelle.
- Une clé d’idempotence stable permet au serveur de reconnaître une répétition et de renvoyer le résultat déjà créé. La clé doit être liée à la même opération et protégée par une contrainte unique en base.
- Le jeton CSRF répond à un autre problème : il aide le serveur à vérifier qu’une modification a été demandée depuis le formulaire attendu. `POST` seul ne protège pas contre le CSRF.
- Les événements `online` et `offline` améliorent le retour visuel, mais ne remplacent pas la gestion d’échec de `fetch` : un navigateur peut se dire en ligne alors que le site n’est pas joignable.

## Lien avec le projet Vroum

Le formulaire de réservation utilise un jeton CSRF et une clé d’idempotence conservée lors d’un nouvel essai ; la base impose l’unicité de cette clé. Le JavaScript traite l’échec réseau, garde le formulaire et propose de réessayer. Les tests automatisés du profil et de la réservation passent dans l’audit du 11 décembre 2026. Le test manuel DevTools > Network > Offline reste à faire ; il ne faut donc pas présenter son résultat comme acquis.

## Limites et vérifications à compléter

- Effectuer le scénario hors ligne dans un navigateur et compter les réservations créées.
- Vérifier que la clé ne peut pas être réutilisée avec un contenu de réservation différent.
- Faire relire cette note par le binôme et ajouter ses propres observations : …
