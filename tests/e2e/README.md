# Tests de bout en bout (navigateur)

Parcours réels dans Chromium, contre un site en marche (par défaut la démonstration `https://mcsd.portfolio2.kimbetien.com`). Outil de développement uniquement : jamais déployé.

| Fichier | Parcours |
|---|---|
| `01-visiteur` | Accueil, projecteur (en marche à l'écran, arrêté hors de l'écran), frise « Notre histoire » (boutons, flèches, points), demande d'adhésion (lignes ajoutées en JavaScript, estimation, anti-robot), refus d'une mauvaise réponse |
| `02-gestionnaire` | Gestionnaire (seul pour les opérations) : double vérification ; tableau de bord ; demande validée en adhésion ; paiement, reçu, annulation ; décès, justificatif, appel au montant ajusté ; appui hors règle accordé et versé ; message ; fiche ; code provisoire ; paramètres et journal refusés |
| `03-administrateur` | Administrateur : arrive sur les adhérents, opérations refusées ; fiche (téléphone, personne, suspension) ; code provisoire ; paramètre futur, texte de l'accueil, compte de gestion ; export, journal (auteurs), sauvegarde |
| `04-consultation` | Consultation (trésorier) : lecture seule |
| `05-adherent` | Espace adhérent sur ordinateur (toutes les pages, reçu, code PIN refusé puis changé) et sur téléphone (barre d'onglets) |
| `06-ecrans` | Les écrans de chaque rôle à 360, 768 et 1280 px : réponse 200, pas de défilement horizontal, captures dans `test-results/` |

## Lancer

Les tests **modifient les données** : on les lance sur une démonstration neuve, puis on la remet à zéro.

```bash
cd tests/e2e
npm install && npx playwright install chromium     # une fois

# 1. Démonstration neuve et codes de démonstration (voir deploy/demo/README.md, « Remise à zéro »)
ssh deploy@<serveur> 'cat ~/mcsd-state/acces-demo.txt' > /tmp/acces-demo.txt

# 2. Les parcours
E2E_URL=https://mcsd.portfolio2.kimbetien.com E2E_ACCES=/tmp/acces-demo.txt npx playwright test
npx playwright show-report rapport                  # rapport détaillé

# 3. Remise à zéro de la démonstration
```

`PW_CHROMIUM=/chemin/vers/chrome` utilise un Chromium déjà installé. Un seul processus de test (`workers: 1`) : les fichiers s'enchaînent et partagent leur état dans `.etat/` (sessions, codes générés). La double vérification est activée par les tests eux-mêmes, en calculant les codes à partir de la clé affichée.
