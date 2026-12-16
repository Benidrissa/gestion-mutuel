# Image de DÉMONSTRATION, pour le serveur partagé derrière Traefik (voir README.md).
# L'installation réelle de la mutuelle se fait sur un hébergement mutualisé, sans Docker :
# docs/deploiement.md.
#
# Contexte de construction : l'archive de scripts/paquet, extraite (code + vendor, sans tests).
FROM php:8.3-apache-bookworm

# zip : modèle Excel et classeur de la reprise des données (ZipArchive).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev \
    && docker-php-ext-install pdo_mysql opcache zip \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers \
    && sed -ri 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && chown -R www-data:www-data /var/run/apache2 /var/lock/apache2 /var/log/apache2

COPY --chmod=644 deploy/demo/apache.conf /etc/apache2/sites-available/000-default.conf
COPY --chmod=644 deploy/demo/php.ini /usr/local/etc/php/conf.d/zz-mcsd.ini
COPY --chown=www-data:www-data . /var/www/html

# Ni root ni port privilégié : Apache écoute sur 8080, Traefik s'y connecte.
USER www-data
EXPOSE 8080
