#!/usr/bin/env bash
# Installe une archive du site sur l'hébergement o2switch (lancé par deploy/o2switch/publier).
#   bash ~/mcsd-archives/installer.sh ~/mcsd-archives/mcsd-AAAAMMJJ-xxxxxxx.tar.gz
#
# Dossiers du compte :
#   ~/mcsd           site en service (.env et storage y restent d'une version à l'autre)
#   ~/mcsd-ancien    version précédente, pour un retour arrière
#   ~/mcsd-archives  archives reçues (3 dernières) et journal des déploiements
# Le domaine pointe sur ~/mcsd/public : seul ce dossier est visible depuis Internet.
set -Eeuo pipefail
umask 022  # le code n'est pas secret ; le .env est posé en 600 à part

ARCHIVE="${1:?archive à installer}"
APP="$HOME/mcsd"
NOUVEAU="$HOME/mcsd-nouveau"
ANCIEN="$HOME/mcsd-ancien"
ARCHIVES="$HOME/mcsd-archives"
# /usr/local/bin/php suit le sélecteur de version de cPanel (8.3) ; /usr/bin/php est la version CGI.
PHP="${PHP:-/usr/local/bin/php}"

journal() { echo "[$(date '+%F %T')] $*" | tee -a "$ARCHIVES/deploiement.log"; }
stop() { echo "ERREUR : $*" >&2; exit 1; }

etape=verification
echec() {
    case $etape in
        maintenance)
            if [ ! -d "$APP" ] && [ -d "$ANCIEN" ]; then mv "$ANCIEN" "$APP"; fi
            "$PHP" "$APP/artisan" up >/dev/null 2>&1 || true
            journal "Échec avant la bascule : l'ancienne version est remise en service, rien n'a changé." ;;
        bascule)
            journal "Échec après la bascule : le site est en maintenance. Retour arrière : deploy/o2switch/README.md." ;;
        *)
            journal "Échec pendant la préparation : rien n'a changé sur le site." ;;
    esac
}
trap echec ERR

# 0. Vérifications, avant de toucher au site.
mkdir -p "$ARCHIVES"
[[ "$(basename "$ARCHIVE")" =~ ^mcsd-[0-9]{8}-[0-9a-f]{7,}\.tar\.gz$ ]] || stop "nom d'archive inattendu : $ARCHIVE"
[ -f "$ARCHIVE" ] || stop "archive introuvable : $ARCHIVE"
"$PHP" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' \
    || stop "PHP 8.3 ou plus requis (cPanel → « Sélectionner une version de PHP »)"
[ -f "$APP/.env" ] || stop "$APP/.env absent : préparez-le d'abord (docs/deploiement.md, étape 5)"
grep -q '^APP_ENV=production$' "$APP/.env" || stop "APP_ENV doit valoir production dans $APP/.env"
grep -q '^APP_DEBUG=false$' "$APP/.env" || stop "APP_DEBUG doit valoir false dans $APP/.env"
grep -q '^APP_KEY=base64:.' "$APP/.env" || stop "APP_KEY vide dans $APP/.env"

# 1. Nouvelle version extraite à côté de celle en service.
etape=preparation
rm -rf "$NOUVEAU"
mkdir -p "$NOUVEAU"
tar -xzf "$ARCHIVE" -C "$NOUVEAU" --strip-components=1
install -m 600 "$APP/.env" "$NOUVEAU/.env"
# Dossier de validation du certificat Let's Encrypt (renouvellement automatique).
if [ -d "$APP/public/.well-known" ]; then cp -a "$APP/public/.well-known" "$NOUVEAU/public/"; fi

if [ -f "$APP/artisan" ]; then
    MISE_A_JOUR=1
    etape=maintenance
    "$PHP" "$APP/artisan" down --retry=60
    "$PHP" "$APP/artisan" mcsd:sauvegarder
    # storage garde les sauvegardes, les justificatifs, les documents et les journaux ; la copie part en maintenance
    # (fichier storage/framework/down), levée à la fin.
    rm -rf "$NOUVEAU/storage"
    cp -a "$APP/storage" "$NOUVEAU/storage"
    rm -rf "$ANCIEN"
    mv "$APP" "$ANCIEN"
else
    # Premier déploiement : ~/mcsd ne contient que la page d'attente et le .env.
    MISE_A_JOUR=0
    rm -rf "$HOME/mcsd-attente"
    mv "$APP" "$HOME/mcsd-attente"
fi

# 2. Bascule, migrations, caches.
etape=bascule
mv "$NOUVEAU" "$APP"
cd "$APP"
"$PHP" artisan migrate --force
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:clear
"$PHP" artisan view:cache
if [ "$MISE_A_JOUR" = 1 ]; then "$PHP" artisan up; fi
etape=fin

# 3. Une seule tâche planifiée, chaque minute (e-mails par lots, tâches quotidiennes, sauvegarde).
LIGNE="* * * * * cd $APP && $PHP artisan schedule:run >> /dev/null 2>&1"
if ! crontab -l 2>/dev/null | grep -F 'artisan schedule:run' >/dev/null; then
    { crontab -l 2>/dev/null || true; echo "$LIGNE"; } | crontab -
    journal "Tâche planifiée ajoutée : $LIGNE"
fi

# 4. On garde les 3 dernières archives.
ls -1t "$ARCHIVES"/mcsd-*.tar.gz | tail -n +4 | xargs -r rm -f

journal "En service : $(basename "$ARCHIVE" .tar.gz)"
if [ "$MISE_A_JOUR" = 0 ]; then
    echo
    echo "Premier déploiement. Créez maintenant l'administrateur principal :"
    echo "  ssh mcsd-o2switch, puis : cd ~/mcsd && php artisan mcsd:create-admin --code-provisoire"
fi
