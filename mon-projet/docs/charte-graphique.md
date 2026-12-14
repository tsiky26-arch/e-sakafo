# Charte graphique E-sakafo

## Identité et ton

- **Nom :** E-sakafo, outil de gestion d’une gargote.
- **Logo :** lettre « E » dans un carré aux angles arrondis ; le nom complet reste visible dans l’en-tête.
- **Ton :** français simple, direct et poli ; les messages donnent le résultat et l’action utile, sans jargon technique.

## Couleurs

| Usage | Couleur | Valeur |
|---|---|---|
| Couleur principale et actions | Vert forêt | `#174F3B` |
| Variante de survol | Vert profond | `#103C2D` |
| Accent et repères | Terre cuite | `#A34A16` |
| Fond général | Crème clair | `#F5F7F2` |
| Texte principal | Vert encre | `#20342B` |
| Texte secondaire | Gris vert | `#5B6B62` |
| Erreur et action destructive | Rouge sombre | `#9C2F25` |

Le vert porte la navigation et les actions principales ; la terre cuite marque les titres de section. Le rouge n’est réservé qu’aux erreurs, annulations et suppressions. Les notices comportent également un symbole et un texte : la couleur n’est jamais le seul indicateur.

## Typographie et mise en page

- Police système sans empattement, sans téléchargement externe.
- Largeur de lecture maximale : 1 120 px ; marges fluides et espaces de 0,65 à 1,5 rem.
- Titres hiérarchisés, tableaux défilables horizontalement sur petit écran et formulaires sur une colonne mobile.
- Les boutons, champs et sélecteurs ont une hauteur minimale de 44 px ; le focus clavier est visible.

## Composants

- **Primaire :** action principale de l’écran, une seule mise en avant par panneau.
- **Secondaire :** navigation, annulation et filtres.
- **Danger :** suppression, archivage ou annulation, toujours accompagnée d’une confirmation.
- **Notice :** icône, texte explicite et rôle accessible `status` ou `alert`.
- **Formulaire :** libellé visible, validation serveur, saisie conservée et erreur au niveau du champ.
- **Liste :** en-têtes de colonnes nommés, état vide avec consigne et filtres partageables par l’URL.

## Accessibilité et validation

La palette a été vérifiée sur les couples de texte et de fond utilisés dans l’interface ; les combinaisons prévues pour le texte courant dépassent le seuil WCAG AA de 4,5:1. L’interface doit être vérifiée de nouveau après tout changement de couleur. La maquette mobile et la maquette de bureau sont dans `maquettes/maquette-niveau-2.svg` ; elles restent à confronter à un test utilisateur extérieur.

