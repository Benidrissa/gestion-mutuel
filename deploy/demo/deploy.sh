#!/usr/bin/env bash
# Déploie la démonstration MCSD sur le serveur (lancé par deploy/demo/publier).
#   deploy.sh <archive.tar.gz>
# Dossiers : ~/mcsd (code, compose.yaml, archives) et ~/mcsd-state (secrets, accès de démonstration).
set -euo pipefail

ARCHIVE="${1:?archive à déployer}"
APP_DIR="${APP_DIR:-$HOME/mcsd}"
STATE_DIR="${STATE_DIR:-$HOME/mcsd-state}"
export MCSD_HOST="${MCSD_HOST:-mcsd.portfolio2.kimbetien.com}"
export MCSD_STATE_DIR="$STATE_DIR"
export MCSD_IMAGE_TAG
MCSD_IMAGE_TAG="$(basename "$ARCHIVE" .tar.gz | sed 's/^mcsd-//')"
[[ $MCSD_IMAGE_TAG =~ ^[0-9]{8}-[0-9a-f]{7,}$ ]] || { echo "Nom d'archive inattendu : $ARCHIVE" >&2; exit 1; }

journal() { echo "[$(date '+%F %T')] $*" | tee -a "$STATE_DIR/deploy.log"; }
umask 077
mkdir -p "$APP_DIR" "$STATE_DIR"
chmod 700 "$STATE_DIR"

# 1. Secrets, générés une seule fois sur le serveur (jamais dans le dépôt).
alea() { head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | cut -c1-32; }
if [ ! -f "$STATE_DIR/db.env" ]; then
    mdp="$(alea)"
    printf 'MARIADB_DATABASE=mcsd\nMARIADB_USER=mcsd\nMARIADB_PASSWORD=%s\nMARIADB_ROOT_PASSWORD=%s\n' "$mdp" "$(alea)" > "$STATE_DIR/db.env"
    proxy_subnet="$(docker network inspect proxy --format '{{range .IPAM.Config}}{{.Subnet}},{{end}}' | sed 's/,$//')"
    cat > "$STATE_DIR/app.env" <<ENV
APP_NAME=MCSD
APP_ENV=demo
APP_KEY=base64:$(head -c 32 /dev/urandom | base64)
APP_DEBUG=false
APP_URL=https://$MCSD_HOST
LOG_CHANNEL=stderr
LOG_LEVEL=info
DB_CONNECTION=mariadb
DB_HOST=mcsd-db
DB_PORT=3306
DB_DATABASE=mcsd
DB_USERNAME=mcsd
DB_PASSWORD=$mdp
SESSION_DRIVER=database
SESSION_LIFETIME=30
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
MAIL_MAILER=log
MAIL_FROM_ADDRESS=contact@mcsd.example
MAIL_FROM_NAME=Mutuelle MCSD (démonstration)
TRUSTED_PROXIES=$proxy_subnet
ENV
    chmod 600 "$STATE_DIR/db.env" "$STATE_DIR/app.env"
    journal "Secrets créés (proxy de confiance : $proxy_subnet)"
fi

# 2. Code et image.
rm -rf "$APP_DIR/src.new"
mkdir -p "$APP_DIR/src.new"
# Le code n'est pas secret : droits ordinaires (le umask 077 ne vaut que pour les secrets).
(umask 022 && tar -xzf "$ARCHIVE" -C "$APP_DIR/src.new" --strip-components=1)
docker build -q -t "mcsd-app:$MCSD_IMAGE_TAG" -f "$APP_DIR/src.new/deploy/demo/Dockerfile" "$APP_DIR/src.new" >/dev/null
rm -rf "$APP_DIR/src"
mv "$APP_DIR/src.new" "$APP_DIR/src"
cp "$APP_DIR/src/deploy/demo/compose.yaml" "$APP_DIR/compose.yaml"
cd "$APP_DIR"
journal "Image mcsd-app:$MCSD_IMAGE_TAG construite"

# 3. Base, migrations, données fictives (premier déploiement seulement).
docker compose up -d --wait db
artisan() { docker compose run --rm --no-deps -l traefik.enable=false app php artisan "$@"; }
artisan migrate --force
artisan view:clear >/dev/null
if [ ! -f "$STATE_DIR/donnees-fictives" ]; then
    artisan db:seed --force
    artisan mcsd:acces-demo > "$STATE_DIR/acces-demo.txt"
    chmod 600 "$STATE_DIR/acces-demo.txt"
    touch "$STATE_DIR/donnees-fictives"
    journal "Données fictives créées ; codes de démonstration dans $STATE_DIR/acces-demo.txt"
fi

# 4. Mise en service, en gardant l'image précédente pour un retour arrière.
[ -f "$STATE_DIR/current_image" ] && cp "$STATE_DIR/current_image" "$STATE_DIR/previous_image"
docker compose up -d --wait --remove-orphans
echo "$MCSD_IMAGE_TAG" > "$STATE_DIR/current_image"
journal "En service : https://$MCSD_HOST (mcsd-app:$MCSD_IMAGE_TAG)"

# Ménage : on garde les deux dernières images et les trois dernières archives.
docker images mcsd-app --format '{{.Tag}}' | grep -vx -e "$MCSD_IMAGE_TAG" -e "$(cat "$STATE_DIR/previous_image" 2>/dev/null || true)" \
    | xargs -r -I{} docker rmi -f "mcsd-app:{}" >/dev/null 2>&1 || true
ls -1t "$APP_DIR"/archives/mcsd-*.tar.gz 2>/dev/null | tail -n +4 | xargs -r rm -f || true
