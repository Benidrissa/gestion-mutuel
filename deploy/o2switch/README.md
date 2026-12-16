# Mise en ligne sur l'hébergement o2switch

Le site de la MCSD est hébergé chez **o2switch** (offre Grow, cPanel), sous le domaine **mutuellemcsd.org**. Le guide général reste `docs/deploiement.md` ; cette page décrit ce qui est déjà en place chez o2switch et comment publier une version.

> **Rien ne se met en production sans l'accord écrit du porteur du projet.**

## Ce qui est en place (16/12/2026)

| Élément | Réglage |
|---|---|
| Domaine | `mutuellemcsd.org` et `www`, racine du document `~/mcsd/public` (seul dossier visible depuis Internet) |
| HTTPS | Certificat Let's Encrypt (outil « Let's Encrypt SSL » de cPanel), renouvelé automatiquement ; couvre aussi `mail.mutuellemcsd.org` |
| PHP | 8.3, choisi dans « Sélectionner une version de PHP ». En ligne de commande et dans la tâche planifiée : `/usr/local/bin/php` (`/usr/bin/php` est la version CGI, à ne pas utiliser) |
| Base de données | MariaDB 11.4 sur le même serveur (`localhost`), base et utilisateur `<utilisateur cPanel>_mcsd`, tous les privilèges, `utf8mb4`. La suite de tests passe sur MariaDB 11.4 |
| Messagerie | Boîte `contact@mutuellemcsd.org`. SMTP `pince.o2switch.net`, port 465, SSL (`MAIL_SCHEME=smtps`). SPF et DKIM valides |
| Limite d'envoi | 180 e-mails par heure pour tout le compte. Le réglage par défaut du site (25 × 4 = 100 par heure) laisse de la marge pour les messages envoyés depuis le webmail |
| Taille des fichiers envoyés | PHP : `upload_max_filesize` et `post_max_size` à **32 Mo** (cPanel → « Sélectionner une version de PHP » → « Options », ou `selectorctl --interpreter=php --version=8.3 --add-options=…` en SSH ; 2 Mo et 8 Mo par défaut chez o2switch). Le site limite lui-même les documents à 16 Mo, les justificatifs de décès et les classeurs de reprise à 5 Mo : la marge laisse le site afficher son propre message |
| Proxy | Aucun : HTTPS et l'adresse du visiteur arrivent directement à PHP, `TRUSTED_PROXIES` reste vide |
| Configuration | `~/mcsd/.env` (droits 600) déjà rempli : `APP_KEY`, base, SMTP. Une copie est gardée hors ligne par le développeur |
| Accès SSH | Par clé, et seulement depuis une adresse IP autorisée, ouverte le temps de la publication (voir « Adresse IP qui change ») |

## Accès SSH (une fois par poste)

1. Mettez les identifiants cPanel dans `~/.config/mcsd/o2switch.env` (`O2_HOST`, `O2_USER`, `O2_PASS`), puis `chmod 600` sur ce fichier. Il n'est jamais versionné.
2. Créez une clé, puis autorisez-la : cPanel → « Accès SSH » → « Gérer les clés SSH » → « Importer une clé », puis « Gérer » → « Autoriser ».

   ```bash
   ssh-keygen -t ed25519 -f ~/.ssh/mcsd_o2switch
   ```

3. Ajoutez à `~/.ssh/config` :

   ```
   Host mcsd-o2switch
       HostName pince.o2switch.net
       User <utilisateur cPanel>
       IdentityFile ~/.ssh/mcsd_o2switch
       IdentitiesOnly yes
   ```

4. Vérifiez : `deploy/o2switch/acces-ssh ouvrir`, puis `ssh mcsd-o2switch php -v` doit afficher PHP 8.3, puis `deploy/o2switch/acces-ssh fermer`.

### Adresse IP qui change

o2switch n'accepte SSH que depuis des adresses IP autorisées, et celle d'une box ou d'un téléphone change souvent. Il n'y a rien à faire à la main :

- **`deploy/o2switch/publier`** autorise l'adresse du moment, publie, puis la retire, même si la publication échoue.
- **Pour une autre intervention en SSH** : `deploy/o2switch/acces-ssh ouvrir` avant, `fermer` après. `liste` montre les adresses autorisées.

Le script ne retire que les adresses qu'il a lui-même ouvertes (notées dans `~/.local/state/mcsd/ssh-ouvertes`). Une adresse ajoutée à la main dans cPanel → « Autorisation SSH » y reste : retirez-la quand elle ne sert plus, car elle finira par être attribuée à quelqu'un d'autre.

## Publier une version

Depuis la branche `main` à jour :

```bash
git switch main && git pull
deploy/o2switch/publier          # demande confirmation ; --oui pour s'en passer
```

Le script construit l'archive (`scripts/paquet`, dernier commit), l'envoie dans `~/mcsd-archives/`, puis lance `installer.sh` sur le serveur, qui :

1. vérifie PHP 8.3 et le `.env` (`APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` rempli) ;
2. met le site en maintenance et fait une sauvegarde de la base (`mcsd:sauvegarder`) ;
3. extrait la nouvelle version à côté de l'ancienne, y recopie `.env` et `storage` ;
4. bascule (l'ancienne version devient `~/mcsd-ancien`), lance les migrations et met en cache configuration, routes et vues ;
5. lève la maintenance, ajoute la tâche planifiée si elle manque, garde les 3 dernières archives.

Si une étape échoue avant la bascule, l'ancienne version est remise en service automatiquement. Journal : `~/mcsd-archives/deploiement.log`.

## Premier déploiement

Le premier passage du script remplace la page d'attente (gardée dans `~/mcsd-attente`, à supprimer ensuite) et crée les tables. Ensuite :

1. Créez l'administrateur principal avec un code provisoire (personne d'autre que lui ne connaîtra son code PIN) : `ssh mcsd-o2switch`, puis
   `cd ~/mcsd && php artisan mcsd:create-admin --nom="Prénom Nom" --identifiant=… --email=… --code-provisoire`.
   Remettez-lui en main propre l'identifiant et le code affiché (valable 48 heures) : à la première connexion, il choisit son code PIN puis active la double vérification.
2. Suivez `docs/deploiement.md`, étapes 10 et 11 (double vérification, paramètres, comptes, textes du site, sauvegardes), puis la liste de contrôle de l'annexe A.

## Retour arrière

```bash
ssh mcsd-o2switch
cd ~ && mv mcsd mcsd-echec && mv mcsd-ancien mcsd
cd mcsd && php artisan config:cache && php artisan route:cache && php artisan up
```

Les migrations ne sont pas défaites. Si la nouvelle version a modifié la base, restaurez la sauvegarde faite juste avant la mise à jour (la plus récente de `storage/app/private/sauvegardes`), comme indiqué dans `docs/deploiement.md`, « Restaurer une sauvegarde ».

## Tâche planifiée

Ajoutée par `installer.sh` au premier déploiement (visible dans cPanel → « Tâches Cron ») :

```
* * * * * cd /home/<utilisateur cPanel>/mcsd && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```
