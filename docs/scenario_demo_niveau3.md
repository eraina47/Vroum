# Scénario de démonstration — Niveau 3, partie 2

## Préparation

- Lancer `php database/migrate.php`, puis `php database/seed.php` après avoir défini `VROUM_SEED_PASSWORD` dans `.env`.
- Comptes seed documentés dans le README : `admin@example.test` (administrateur), `manager@example.test` (gestionnaire) et `client@example.test` (utilisateur/client). Leur mot de passe est la valeur de `VROUM_SEED_PASSWORD` au moment du seed ; ne pas la mettre dans le rapport.
- Les adresses `.test` ne sont pas des boîtes de réception publiques. Pour les étapes e-mail, configurer une boîte de test accessible et utiliser une adresse de démonstration `…`, ou un outil de capture SMTP. Accès / lien de capture : …
- La réservation servant au changement de statut et la voiture servant au test de disponibilité : …

## Déroulé — huit étapes

1. **Réinitialisation de mot de passe — client.** Ouvrir « Mot de passe oublié », demander le lien pour le compte de démonstration ayant une boîte de test accessible, ouvrir le lien reçu, définir un nouveau mot de passe et se reconnecter. Boîte et compte utilisés : …
2. **Vérification à l’inscription — nouveau client.** Créer un compte avec une adresse de test accessible, récupérer le lien reçu et vérifier l’adresse. Ne pas utiliser une adresse `example.test` comme si elle recevait réellement du courrier. Adresse / boîte de test : …
3. **Statut et historique — gestionnaire.** Se connecter avec `manager@example.test`, ouvrir la réservation `…`, changer son statut depuis l’action prévue et montrer l’entrée correspondante dans l’historique.
4. **Corbeille et restauration — gestionnaire.** Créer un client de démonstration temporaire `…`, le supprimer logiquement, le retrouver dans `/corbeille`, puis le restaurer. Garder les données seed permanentes intactes.
5. **Alerte de disponibilité — gestionnaire.** Ouvrir le tableau de bord et présenter l’alerte de stock bas / retard ainsi que son lien filtré. **Étape actuellement bloquée :** l’audit n’a pas trouvé ces alertes dans le tableau de bord ; ne pas prétendre les démontrer avant leur ajout.
6. **Langue persistante — client.** Dans `/profil`, choisir English, enregistrer, se déconnecter puis se reconnecter et montrer que la langue vient de la préférence enregistrée. Les tests de profil du 11 décembre 2026 couvrent la persistance après reconnexion.
7. **Journal — administrateur.** Se connecter avec `admin@example.test`, ouvrir `/admin/journal`, filtrer si besoin et retrouver les opérations montrées aux étapes précédentes. Identifiants des actions / résultat observé : …
8. **Perte de connexion — client.** Ouvrir le formulaire de réservation. Dans DevTools > Network, sélectionner Offline, soumettre, constater le message et la conservation de la saisie, repasser en ligne et cliquer « Réessayer ». Vérifier dans les réservations qu’une seule ligne a été créée. **Résultat du test manuel : à compléter après exécution : …**

## Résultats de la démonstration

Date : …  ·  Personnes présentes : …  ·  Échec ou correction observés : …

Ce document est un script à exécuter. Il ne constitue pas une preuve que la démonstration a déjà eu lieu.
