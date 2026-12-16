# Manuel de prise en main (administrateur principal et gestionnaire)

`manuel-gestion-mcsd.pdf` est le manuel à remettre à l'administrateur principal et aux gestionnaires : connexion et double vérification, paramètres, comptes, textes du site, documents à télécharger, journal et sauvegardes (administrateur) ; demandes, adhésions, paiements, décès et appels, messages, reprise des registres (gestionnaire) ; fiche adhérent ; aide-mémoire des règles et questions fréquentes.

Les captures montrent uniquement les **données fictives** (`php artisan migrate:fresh --seed`). Le manuel n'est pas mis dans l'archive de déploiement.

## Mettre à jour le manuel

Après un changement d'écran ou de règle : modifier `manuel-gestion.html`, refaire les captures concernées, puis régénérer le PDF.

```bash
# 1. Site local avec données fictives (base SQLite jetable), et codes de démonstration
scripts/dev php artisan migrate:fresh --seed
scripts/dev php artisan mcsd:acces-demo > /tmp/acces-demo.txt
docker run -d --rm --name mcsd-manuel -p 127.0.0.1:8123:8000 --user "$(id -u):$(id -g)" -e HOME=/tmp \
  -v "$PWD:/app" -w /app mcsd-php-dev:8.3 php artisan serve --host=0.0.0.0 --port=8000

# 2. Captures (Playwright installé à part : npm install playwright, dans un dossier d'outils).
#    LANG=fr_FR.UTF-8 : sans elle, Chromium affiche les champs date au format américain (12/16/2026).
export LANG=fr_FR.UTF-8
NODE_PATH=<outils>/node_modules node docs/manuel/outils/captures.cjs /tmp/acces-demo.txt /tmp/manuel
scripts/dev php artisan mcsd:acces-demo > /tmp/acces-demo.txt
NODE_PATH=<outils>/node_modules node docs/manuel/outils/complement.cjs /tmp/acces-demo.txt /tmp/manuel
scripts/dev php artisan mcsd:acces-demo > /tmp/acces-demo.txt
NODE_PATH=<outils>/node_modules node docs/manuel/outils/documents.cjs /tmp/acces-demo.txt /tmp/manuel   # documents à télécharger (3.5)
docker stop mcsd-manuel
# copier les captures retenues dans docs/manuel/captures (1 600 px de large au plus, JPEG qualité 80)

# 3. PDF (python avec pypdf et pdfplumber)
NODE_PATH=<outils>/node_modules node docs/manuel/outils/generer-pdf.cjs \
  docs/manuel/manuel-gestion.html docs/manuel/manuel-gestion-mcsd.pdf <python>
```

Le sommaire et ses numéros de page sont construits par `generer-pdf.cjs` à partir des titres.
