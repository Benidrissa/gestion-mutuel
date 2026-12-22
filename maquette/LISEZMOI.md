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

Depuis le 22/12/2026, la charte graphique du site reprend les couleurs du logo. Les fichiers de ce dossier et la maquette en ligne gardent l'ancien vert `#1F5D4C` : pour les couleurs, ce tableau et `public/css/app.css` font foi.

| Élément | Valeur |
|---|---|
| Couleur principale (bleu du logo) : boutons, liens, menu, information | `#0C578B` (fond clair `#E4F0FA`) |
| Marine : titres, sigle de l'en-tête, slogan, survol des boutons et des liens. Sur l'accueil, le nom de la mutuelle reste à l'encre du texte : sous le projecteur, il prend ainsi la couleur exacte de la lumière | `#0A3A5E` |
| Turquoise : ce qui est en règle (actif, à jour, payé, somme collectée) | `#0B6F7B` (fond clair `#DDF4F6`, bordure `#B4DEE3`) |
| Orange : ce qui demande l'attention (en cours, en attente, frais dû) | `#9A5200` (fond clair `#FDEFD8`, bordure `#F0D4A3`) |
| Rouge : alerte, retard, erreur, compteurs | `#B22436` (fond clair `#FCE7EC`) |
| Lumière du projecteur de l'accueil et illustrations (teintes de l'emblème, trop claires pour un texte ; ajoutées le 21/12/2026) | rouge `#C9384F`, orange `#DF9330`, bleu `#23729F`, turquoise `#339EAD` |
| Texte | `#17212B` ; texte secondaire `#55616E` |
| Fond de page | `#F4F6F9` ; cartes blanches, bordures `#DDE3EA`, bordure des champs `#C4CCD6` |
| Contour de l'élément actif au clavier | `#4F93CB` |
| Polices | Manrope (titres), Inter (texte) |
| Champs | 48 px de haut, texte 16 px |
| Boutons et zones à toucher | 44 à 48 px de haut au moins |
| Points de rupture | 760 px (tableaux), 900 px (menu public), 1024 px (menu latéral) |

### Associer les couleurs

- **Une famille domine.** Marine, bleu et turquoise sont trois teintes voisines : elles portent les titres, les boutons, les liens et les états ordinaires. L'orange, complémentaire du bleu, et le rouge ne viennent qu'en accent, là où il faut attirer l'œil.
- **Les grandes surfaces restent neutres** : à peu près 60 % de fond et de cartes, 30 % de bleu et de marine, 10 % au plus de turquoise, d'orange et de rouge. Les gris portent une pointe de bleu pour s'accorder au reste.
- **Une couleur, un sens**, le même sur tous les écrans : bleu pour ce qui se touche et pour l'information, turquoise pour ce qui est en règle, orange pour ce qui attend, rouge pour l'alerte et le retard. Le sens est toujours écrit aussi : jamais la couleur seule.
- **Les quatre couleurs côte à côte**, comme dans l'emblème, sont réservées à l'accueil public (chiffres clés, objectifs, coordonnées, projecteur).
- **Un texte de couleur se pose sur du blanc ou sur son propre fond clair**, jamais sur le fond clair d'une autre couleur ; le contraste reste d'au moins 4,5 pour 1 (3 pour 1 pour un contour).
