# Mettre le site en ligne — guide pas à pas

Ce guide s'adresse à la personne qui installe le site de la MCSD sur l'hébergement, sans être informaticienne. Suivez les étapes dans l'ordre et cochez-les au fur et à mesure. Les écrans de l'hébergeur changent d'une offre à l'autre : les noms donnés ici sont ceux d'un hébergement avec **cPanel**, le plus courant.

> **Rien ne se met en production sans l'accord écrit du porteur du projet.** Pour un essai, utilisez un sous-domaine (par exemple `essai.votre-domaine`) et uniquement des données fictives.

---

## 0. Ce qu'il faut avant de commencer

Demandez ou vérifiez auprès de l'hébergeur :

| Élément | Valeur attendue | Où le voir dans cPanel |
|---|---|---|
| PHP | **8.3 ou plus** | « Sélectionner une version de PHP » ou « MultiPHP Manager » |
| Extensions PHP | `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `sodium` (recommandée) | même écran, onglet « Extensions » |
| Base de données | MySQL 8 ou MariaDB 10.6 et plus | « Bases de données MySQL » |
| Accès SSH ou « Terminal » | Fortement recommandé | « Terminal » ou « Accès SSH » |
| Tâches planifiées | Une tâche chaque minute | « Tâches Cron » |
| Messagerie | Une adresse au nom de domaine (ex. `contact@votre-domaine`) | « Comptes de messagerie » |
| Limite d'envoi d'e-mails | Nombre par heure | à demander à l'hébergeur |
| Certificat HTTPS gratuit | AutoSSL ou Let's Encrypt | « SSL/TLS Status » |

Notez la limite d'envoi d'e-mails : vous la reporterez dans les paramètres du site (étape 10).

---

## 1. Préparer l'archive du site

L'archive contient le site et toutes ses bibliothèques : rien à installer ni à compiler sur le serveur.

Le développeur la prépare avec :

```bash
scripts/dev composer install      # une seule fois
scripts/paquet                    # crée build/mcsd-AAAAMMJJ-xxxxxxx.tar.gz
```

Vous recevez un fichier `mcsd-AAAAMMJJ-xxxxxxx.tar.gz`.

## 2. Créer la base de données

Dans cPanel, « Bases de données MySQL » :

1. Créez une base, par exemple `utilisateur_mcsd`.
2. Créez un utilisateur, par exemple `utilisateur_mcsd`, avec un **mot de passe long** (générateur de cPanel). Notez-le.
3. Ajoutez l'utilisateur à la base avec **tous les privilèges**.

## 3. Envoyer les fichiers

1. Ouvrez le « Gestionnaire de fichiers ».
2. Placez-vous dans votre dossier personnel (au même niveau que `public_html`, **pas dedans**).
3. Envoyez l'archive, puis faites « Extraire ». Un dossier `mcsd` apparaît.

Les dossiers `mcsd/storage` et `mcsd/bootstrap/cache` doivent être modifiables par PHP (droits 755 ; 775 si l'hébergeur le demande).

## 4. Faire pointer le domaine vers le dossier `public`

Seul le dossier `mcsd/public` doit être visible depuis Internet : le reste (configuration, sauvegardes, justificatifs de décès) ne doit jamais l'être.

- **Le plus simple** : cPanel, « Domaines », modifiez la « Racine du document » du domaine (ou du sous-domaine) pour `mcsd/public`.
- **Si l'hébergeur impose `public_html`** : copiez le *contenu* de `mcsd/public` dans `public_html`, puis dans `public_html/index.php` remplacez les deux chemins `__DIR__.'/../` par `__DIR__.'/../mcsd/`. Ne copiez rien d'autre dans `public_html`.

## 5. Remplir le fichier de configuration `.env`

Dans `mcsd`, copiez `.env.example` en `.env`, puis modifiez ces lignes (laissez les autres) :

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://votre-domaine

DB_CONNECTION=mysql          # ou mariadb
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=utilisateur_mcsd
DB_USERNAME=utilisateur_mcsd
DB_PASSWORD=le-mot-de-passe-de-l-etape-2

SESSION_SECURE_COOKIE=true

MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=mail.votre-domaine      # serveur sortant indiqué par cPanel
MAIL_PORT=587
MAIL_USERNAME=contact@votre-domaine
MAIL_PASSWORD=mot-de-passe-de-la-boite
MAIL_FROM_ADDRESS="contact@votre-domaine"
MAIL_FROM_NAME="Mutuelle MCSD"
```

Le fichier `.env` contient des mots de passe : ne l'envoyez à personne, ne le mettez dans aucun dépôt.

## 6. Installer la base et créer l'administrateur

Dans « Terminal » (ou en SSH), placez-vous dans le dossier :

```bash
cd ~/mcsd
php artisan key:generate --force       # une seule fois : crée la clé APP_KEY
php artisan migrate --force            # crée les tables et les paramètres initiaux
php artisan mcsd:create-admin          # crée le compte de l'administrateur principal
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Si `php` n'est pas la bonne version, l'hébergeur indique la commande exacte (par exemple `php8.3` ou `/opt/cpanel/ea-php83/root/usr/bin/php`) : utilisez-la partout, y compris pour la tâche planifiée.

**Gardez une copie de la ligne `APP_KEY` du fichier `.env`** dans un endroit sûr (hors ligne) : sans elle, les doubles vérifications ne peuvent pas être relues après une restauration.

## 7. Activer HTTPS

cPanel, « SSL/TLS Status » : lancez AutoSSL pour le domaine. Le site redirige ensuite tout seul de `http://` vers `https://`.

## 8. Ajouter la tâche planifiée (une seule)

cPanel, « Tâches Cron », « Chaque minute » (`* * * * *`), commande :

```bash
cd /home/VOTRE-UTILISATEUR/mcsd && php artisan schedule:run >> /dev/null 2>&1
```

Elle envoie les e-mails par lots, passe les adhérents à « actif » à la fin de leur carence, envoie les rappels et les messages de retard, archive les vieilles demandes et fait la sauvegarde de la nuit.

## 9. Messagerie : éviter le courrier indésirable

1. Créez la boîte `contact@votre-domaine` (« Comptes de messagerie »).
2. cPanel, « Délivrabilité des e-mails » : vérifiez que **SPF** et **DKIM** sont « valides » ; sinon, cliquez sur « Réparer ».
3. Envoyez-vous un message de test depuis l'écran Communications du site (étape 10).

## 10. Première connexion et réglages

1. Allez sur `https://votre-domaine/connexion`, connectez-vous avec l'identifiant et le code PIN de l'étape 6.
2. **Activez la double vérification** : installez une application d'authentification gratuite sur votre téléphone, scannez le QR code, **notez les 8 codes de secours** sur papier, rangés en lieu sûr.
3. Ouvrez **Paramètres** :
   - vérifiez les règles (frais, carence, appui, montant par position, délai) ;
   - réglez « E-mails par lot » et « Lots par heure » pour rester sous la limite de l'hébergeur (par exemple 25 × 4 = 100 par heure) ;
   - créez les comptes des gestionnaires (et du trésorier en « Consultation ») : remettez à chacun, en main propre, le code provisoire affiché une seule fois ;
   - saisissez les textes du site public (histoire, objectifs, contact, données personnelles).

## 11. Sauvegardes

- **Automatique** : chaque nuit à 2 h, dans `mcsd/storage/app/private/sauvegardes` (dossier non public), gardée 30 jours.
- **Copie hors du serveur** : chaque semaine, Paramètres → Sauvegardes → « Télécharger », et rangez le fichier sur un support sûr (il contient des données personnelles).
- Activez aussi les sauvegardes proposées par l'hébergeur si elles existent.

### Restaurer une sauvegarde

Sur une base **vide** (nouvel hébergement, ou après accord du bureau) :

```bash
cd ~/mcsd
php artisan migrate:fresh --force                       # ATTENTION : vide la base
php artisan mcsd:restaurer mcsd-AAAA-MM-JJ-HHMMSS.json.gz
```

Le fichier doit se trouver dans `storage/app/private/sauvegardes/` (ou indiquez son chemin complet). Remettez la même `APP_KEY` dans `.env` que lors de la sauvegarde.

**Testez une restauration** au moins une fois, sur le sous-domaine d'essai, avant la mise en service.

## 12. Mettre à jour le site (nouvelle version)

1. Faites une sauvegarde (Paramètres → « Faire une sauvegarde maintenant ») et téléchargez-la.
2. Envoyez la nouvelle archive et extrayez-la **à côté** de l'ancienne (par exemple `mcsd-nouveau`).
3. Copiez dans le nouveau dossier : le fichier `.env` et le dossier `storage` de l'ancien.
4. Renommez `mcsd` en `mcsd-ancien`, puis `mcsd-nouveau` en `mcsd`.
5. Dans le Terminal : `cd ~/mcsd && php artisan migrate --force && php artisan config:cache && php artisan route:cache && php artisan view:cache`.

## 13. En cas de problème

| Symptôme | Que faire |
|---|---|
| Page blanche ou « Erreur 500 » | Lisez la fin de `mcsd/storage/logs/laravel.log`. Vérifiez les droits de `storage` et `bootstrap/cache`. |
| Les e-mails ne partent pas | Écran Communications : « File d'envoi ». Vérifiez la tâche planifiée (étape 8) et les réglages SMTP (étape 5). |
| Les adhérents ne passent pas « actifs » | La tâche planifiée ne tourne pas : vérifiez l'étape 8. |
| Administrateur : téléphone perdu | Utilisez un code de secours. Sinon, dans le Terminal : `php artisan mcsd:reset-2fa admin`, puis réactivez la double vérification à la connexion suivante. |
| Plus aucun administrateur ne peut se connecter | Dans le Terminal : `php artisan mcsd:create-admin` avec un autre identifiant. |

---

## Annexe A — Liste de contrôle avant la mise en service

- [ ] Accord écrit du porteur du projet.
- [ ] HTTPS actif, `http://` redirige vers `https://`.
- [ ] `.env` : `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`.
- [ ] `https://votre-domaine/.env` affiche une erreur (le fichier n'est pas visible).
- [ ] Tâche planifiée active (un e-mail de test est bien parti).
- [ ] SPF et DKIM valides.
- [ ] Double vérification activée par l'administrateur, codes de secours rangés.
- [ ] Paramètres vérifiés, limite d'e-mails réglée.
- [ ] Une sauvegarde téléchargée et **une restauration réussie** sur le sous-domaine d'essai.
- [ ] Copie de `APP_KEY` rangée en lieu sûr.
- [ ] Aucune donnée fictive en production (la base est créée par `migrate`, jamais par `db:seed`).

## Annexe B — Reprise des registres existants (fichiers CSV)

Les adhérents déjà inscrits sur papier ou dans Excel peuvent être importés. Enregistrez le tableau Excel en **CSV (séparateur point-virgule), UTF-8**. Dates au format `jj/mm/aaaa`.

**adherents.csv** — une ligne par adhérent principal :

```
matricule;nom;prenoms;date_naissance;sexe;telephone;second_telephone;email;quartier;date_adhesion;statut;ayant_droit_nom;ayant_droit_lien;ayant_droit_telephone;solde_ouverture
MCSD-0042;KOFFI;Aya Marie;14/03/1970;F;07 00 00 00 42;;;Cocody;10/01/2019;actif;KOFFI Jean;frère;05 00 00 00 11;-3000
```

- `matricule` : celui déjà utilisé sur les reçus et cartes ; laissez vide pour en attribuer un nouveau.
- `statut` : `actif` (par défaut), `suspendu`, `parti` ou `decede`.
- `solde_ouverture` : négatif si l'adhérent doit de l'argent, positif s'il a une avance, 0 sinon.

**personnes.csv** — une ligne par personne déclarée (hors adhérent principal) :

```
matricule;nom;lien;lien_detail;date_naissance;sexe;date_declaration
MCSD-0042;KOFFI Junior;enfant;;03/09/2012;M;10/01/2019
MCSD-0042;KOUASSI Awa;autre;Mère;;F;15/06/2021
```

- `lien` : `conjoint`, `enfant` ou `autre` (avec `lien_detail`, ex. mère).

Vérifiez d'abord, sans rien enregistrer, puis importez :

```bash
php artisan mcsd:importer adherents adherents.csv --essai
php artisan mcsd:importer adherents adherents.csv
php artisan mcsd:importer personnes personnes.csv --essai
php artisan mcsd:importer personnes personnes.csv
```

Chaque erreur est signalée avec son numéro de ligne ; tant qu'il en reste une, rien n'est enregistré. Les frais initiaux sont considérés comme payés ; la carence est calculée à partir de la date d'adhésion ou de déclaration. Ensuite, les adhérents qui ont une adresse e-mail peuvent recevoir leur lien d'activation (fiche → « Accès en ligne ») ; les autres reçoivent un code provisoire de l'administrateur.
