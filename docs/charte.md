# Charte Vroum

## Nom

**Vroum**, écrit en texte. Pas de logo image, pas d’emoji.

## Couleurs

Toutes les couleurs sont des variables CSS au début de `public/css/vroum.css`. Une règle utilise `var(--v-…)`, pas un code couleur.

| Rôle | Variable | Clair | Sombre |
|---|---|---|---|
| Principale (violet) : boutons | `--v-primary` | `#4a35b0` | `#5b46c9` |
| Principale en texte : liens, prix | `--v-primary-text` | `#4a35b0` | `#b3a8ff` |
| Accent (corail) : lien actif, décor, badges | `--v-accent` | `#e2877b` | `#e2877b` |
| Danger | `--v-danger` | `#b23a2b` | `#b23a2b` |
| Fond de page | `--v-bg` | `#eceef4` | `#181a22` |
| Carte | `--v-surface` | `#ffffff` | `#23262f` |
| Texte | `--v-ink` | `#1d2030` | `#eceef6` |
| Texte discret | `--v-muted` | `#565b6e` | `#adb1c4` |

## Typographie

- Titres et nom : **Outfit**, 700 ou 800 (`--v-font-title`).
- Texte, boutons, champs : **Inter**, 400 à 600 (`--v-font-body`).
- Secours si Google Fonts ne charge pas : police du système.

## Boutons : 3 niveaux

| Niveau | Classe | Usage |
|---|---|---|
| Principal | `.btn-primary` | L’action attendue : Se connecter, Réserver, Enregistrer, Confirmer |
| Secondaire | `.btn-secondary` | Annuler, Filtrer, Modifier le rôle, Restaurer |
| Danger | `.btn-danger` | Supprimer, Refuser, Indisponible, réinitialiser un mot de passe |

## Ton des messages

- On vouvoie, avec des phrases courtes et sans jargon technique.
- Un bouton commence par un verbe : « Créer une réservation ».
- Pendant une action : le nom de l’action suivi de « en cours… » (« Connexion en cours… »). Ce texte se déclare avec `data-loading` sur le bouton.
- Une erreur dit ce qui ne va pas et comment le corriger.
- Pas d’emoji, pas de points d’exclamation.

## Contraste mesuré

Formule WCAG 2.1, valeurs arrondies vers le bas. Seuil : 4,5:1 pour le texte.

| Paire texte / fond | Clair | Sombre |
|---|---|---|
| Texte / fond de page | 13,90:1 | 14,98:1 |
| Texte / carte | 16,13:1 | 13,04:1 |
| Texte / fond secondaire | 14,81:1 | 11,67:1 |
| Texte discret / fond de page | 5,80:1 | 8,15:1 |
| Texte discret / carte | 6,73:1 | 7,09:1 |
| Texte discret / fond secondaire | 6,18:1 | 6,35:1 |
| Lien et prix / fond de page | 7,45:1 | 8,23:1 |
| Lien et prix / carte | 8,65:1 | 7,16:1 |
| Lien et prix / fond secondaire | 7,94:1 | 6,41:1 |
| Bouton principal | 8,65:1 | 6,63:1 |
| Bouton principal survolé | 10,86:1 | 8,25:1 |
| Bouton danger | 5,94:1 | 5,94:1 |
| Bouton danger survolé | 7,75:1 | 7,75:1 |
| Message d’erreur / carte | 5,94:1 | 7,53:1 |
| Avertissement / carte | 6,80:1 | 9,62:1 |
| Accent en texte / fond de page | 5,78:1 | 7,89:1 |
| Badge accent | 6,57:1 | 6,57:1 |
| Badge succès | 8,90:1 | 8,90:1 |
| Badge avertissement | 8,84:1 | 8,84:1 |
| Menu : texte | 11,61:1 | 12,30:1 |
| Menu : texte discret | 7,50:1 | 7,95:1 |
| Menu : lien actif | 4,85:1 | 5,14:1 |
| Paramètres : texte | 9,54:1 | 10,31:1 |
| Bandeau : texte discret (point le plus clair) | 5,18:1 | 5,18:1 |
| Alerte succès | 14,79:1 | 7,96:1 |
| Alerte erreur | 13,51:1 | 9,30:1 |
| Alerte avertissement | 14,23:1 | 7,95:1 |
| Alerte information | 13,21:1 | 12,05:1 |

Repères non textuels (seuil 3:1) :

| Élément | Clair | Sombre |
|---|---|---|
| Bordure de champ / carte | 3,80:1 | 4,12:1 |
| Focus / fond de page | 7,45:1 | 11,15:1 |
| Focus / carte | 8,65:1 | 9,70:1 |
| Focus sur le menu | 8,20:1 | 8,68:1 |

Non soumis au seuil : les boutons désactivés. Les halos décoratifs du bandeau ne sont pas pris en compte dans le calcul.

## Corrections apportées

Mesures faites dans le navigateur (Chromium) avant puis après, à 360, 768 et 1280 px, en clair et en sombre.

| Élément | Mode | Avant | Après |
|---|---|---|---|
| Récapitulatif de réservation (texte sur fond resté clair) | sombre | 1,09:1 | plus de fond clair |
| « Vroum » du pied de page | clair | 2,26:1 | corrigé |
| Message « véhicule indisponible » | sombre | 3,33:1 | corrigé |
| Bouton « Terminer » | clair | 3,34:1 | corrigé |
| Bouton « Supprimer » contour | clair | 3,36:1 | corrigé |
| Bouton principal | sombre | 3,38:1 | corrigé |
| Texte du bandeau d’accueil | clair et sombre | 3,94:1 | corrigé |
| Pagination désactivée | clair | 4,14:1 | corrigé |
| Texte discret sur fond de page | clair | 4,23:1 | corrigé |
| Prix des voitures | sombre | 4,46:1 | corrigé |

Résultat après correction : aucun texte affiché sous 4,5:1 sur les pages parcourues.

## Clavier et libellés

- Lien « Aller au contenu » au premier Tab.
- Ordre sur la page de connexion : lien d’évitement, Vroum, menu, Paramètres, Connexion, Créer un compte, e-mail, mot de passe, Se connecter, liens.
- Focus visible : contour de 3 px.
- Paramètres : ouvert au clavier, le focus entre dans le panneau ; Échap le ferme et revient au bouton.
- Erreur de saisie : le message est relié au champ et le premier champ en erreur reçoit le focus.
- Libellés : aucun champ sans libellé sur les pages parcourues.

## Test utilisateur « réserver une voiture »

À remplir avec une personne hors du binôme.

| Date | Personne | Largeur | Où elle a hésité | Remarque | Suite donnée |
|---|---|---|---|---|---|
| | | | | | |
