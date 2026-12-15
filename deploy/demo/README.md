# Démonstration sur le serveur partagé

Démonstration du site MCSD, **avec des données fictives uniquement**, sur le serveur qui héberge déjà d'autres démonstrations derrière un Traefik commun. L'installation réelle de la mutuelle se fait sur un hébergement mutualisé, sans Docker : voir `docs/deploiement.md`.

## Publier

```bash
MCSD_DEMO_SSH=deploy@<serveur> deploy/demo/publier
```

Le script construit l'archive (`scripts/paquet`, depuis le dernier commit), l'envoie dans `~/mcsd/archives/`, puis lance `deploy.sh` sur le serveur. Variables de `deploy.sh` : `MCSD_HOST` (par défaut `mcsd.portfolio2.kimbetien.com`), `APP_DIR`, `STATE_DIR`.

## Sur le serveur

| Dossier | Contenu |
|---|---|
| `~/mcsd` | `src/` (archive extraite), `compose.yaml`, `deploy.sh`, `archives/` (3 dernières) |
| `~/mcsd-state` (700) | `app.env` et `db.env` (secrets générés au premier déploiement), `acces-demo.txt` (codes provisoires de démonstration), `current_image`, `previous_image`, `deploy.log` |

Conteneurs du projet Compose `mcsd` : `app` (PHP 8.3 + Apache sur le port 8080, sans root ni capacité, réseau Traefik et réseau interne), `scheduler` (`php artisan schedule:work`, équivalent de la tâche cron), `db` (MariaDB 10.11, réseau interne sans accès à Internet, alias `mcsd-db`). Traefik termine HTTPS (certificat Let's Encrypt) ; `TRUSTED_PROXIES` vaut le sous-réseau du réseau `proxy`, pour que l'application sache que la requête est en HTTPS. Les e-mails sont écrits dans le journal (`MAIL_MAILER=log`), jamais envoyés.

## Comptes de démonstration

Au premier déploiement, les données fictives sont créées, puis `mcsd:acces-demo` donne un code provisoire aléatoire (7 jours) à `admin`, `gestionnaire`, `tresorier` et `MCSD-0001` : les codes connus des données fictives ne marchent pas. Les codes sont dans `~/mcsd-state/acces-demo.txt`. À la première connexion, chacun choisit son code PIN ; les comptes de gestion activent ensuite la double vérification. Pour de nouveaux codes :

```bash
cd ~/mcsd && MCSD_IMAGE_TAG=$(cat ~/mcsd-state/current_image) MCSD_STATE_DIR=~/mcsd-state MCSD_HOST=mcsd.portfolio2.kimbetien.com \
  docker compose exec app php artisan mcsd:acces-demo
```

## Retour arrière, journaux, arrêt

```bash
cd ~/mcsd && export MCSD_STATE_DIR=~/mcsd-state MCSD_HOST=mcsd.portfolio2.kimbetien.com
MCSD_IMAGE_TAG=$(cat ~/mcsd-state/previous_image) docker compose up -d     # image précédente
MCSD_IMAGE_TAG=$(cat ~/mcsd-state/current_image) docker compose logs -f app
MCSD_IMAGE_TAG=$(cat ~/mcsd-state/current_image) docker compose down       # arrêt (les volumes restent)
```

Le retour arrière ne défait pas les migrations : une migration destructive se prépare avec une sauvegarde (`php artisan mcsd:sauvegarder`).

## Remise à zéro (données fictives neuves, nouveaux codes)

```bash
cd ~/mcsd && export MCSD_IMAGE_TAG=$(cat ~/mcsd-state/current_image) MCSD_STATE_DIR=~/mcsd-state MCSD_HOST=mcsd.portfolio2.kimbetien.com
docker compose down -v && rm -f ~/mcsd-state/donnees-fictives
bash ~/mcsd/deploy.sh ~/mcsd/archives/mcsd-$MCSD_IMAGE_TAG.tar.gz    # recrée la base, les données et les codes
cat ~/mcsd-state/acces-demo.txt
```

`down -v` efface les volumes du seul projet `mcsd` (base et fichiers) : aucun autre projet du serveur n'est touché. Les secrets de `~/mcsd-state` sont gardés.
