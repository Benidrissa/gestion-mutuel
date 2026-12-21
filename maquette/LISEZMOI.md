# Maquette des 19 écrans

- **Maquette cliquable en ligne** (à regarder en premier) : https://claude.ai/artifact/3m5vx8yu9pSzVJRTQSLncy
  - pages 1 à 3 : écrans en largeur ordinateur (visiteur, adhérent, gestion) ;
  - pages 4 à 6 : les mêmes écrans en largeur téléphone (390 px).
- **Fichiers de ce dossier** : le code HTML de chaque écran (version 4, mobile d'abord). Ils servent de référence pour la structure, les textes, les couleurs et les règles CSS (barre d'onglets, tableaux en cartes, tailles des champs et des boutons).

À savoir :

- Ces fichiers sont faits pour l'outil de maquette : la ligne `<script src="./support.js">` et les balises `<x-dc>` / `<helmet>` lui appartiennent. Ouverts seuls dans un navigateur, ils s'affichent en grande partie, mais ce ne sont pas des gabarits à copier tels quels : reproduire le rendu dans les gabarits Blade.
- Toutes les données sont fictives.
- Le bandeau « Démonstration » et l'encadré « Accès de démonstration » n'existent que dans la maquette.

Correspondance écran → fichier : voir `docs/03-ecrans.md` (le nom entre parenthèses, par exemple `GestionDeces`, est le nom du fichier `GestionDeces.dc.html`).

## Repères visuels

| Élément | Valeur |
|---|---|
| Couleur principale (vert) | `#1F5D4C` (survol `#143F34`, fond clair `#E5EFEA`) |
| Alerte | `#9E3324` |
| Couleurs du logo (slogan, chiffres clés ; ajoutées le 16/12/2026) | marine `#002060`, bleu `#1B669F`, turquoise `#0B6F7B`, rouge `#B3203F`, orange `#9A5200` |
| Lumière du projecteur de l'accueil (teintes de l'emblème, trop claires pour un texte ; ajoutées le 21/12/2026) | rouge `#C9384F`, orange `#DF9330`, bleu `#23729F`, turquoise `#339EAD` |
| Texte | `#1B1F1D` ; texte secondaire `#5A625E` |
| Fond de page | `#F6F5F1` ; cartes blanches, bordures `#E2E0D8`, bordure des champs `#CFCCC2` |
| Polices | Manrope (titres), Inter (texte) |
| Champs | 48 px de haut, texte 16 px |
| Boutons et zones à toucher | 44 à 48 px de haut au moins |
| Points de rupture | 760 px (tableaux), 900 px (menu public), 1024 px (menu latéral) |
