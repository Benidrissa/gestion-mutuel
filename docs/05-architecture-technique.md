# 5. Architecture technique

*Proposition à confirmer avec l'offre d'hébergement réellement souscrite (version de PHP, base de données, accès SSH, tâches planifiées, limite d'envoi des e-mails). L'agent vérifie ces points avant le lot 0 et adapte si besoin.*

## 5.1 Choix proposé

| Élément | Choix | Pourquoi |
|---|---|---|
| Langage | PHP 8.2 ou plus | Disponible sur presque tous les hébergements mutualisés, sans surcoût |
| Cadre | Laravel 11 (ou version stable du moment) | Authentification, files d'attente sur base de données, tâches planifiées, migrations, tests : tout est inclus et gratuit |
| Base de données | MySQL 8 ou MariaDB 10.6+ | Fournie avec l'hébergement |
| Pages | Blade rendu côté serveur, CSS écrit à la main d'après la maquette | Pages légères pour les téléphones et les connexions lentes ; pas de service tiers |
| JavaScript | Le minimum (menus, aperçus de calcul) ; Alpine.js servi depuis le site si besoin | Le site doit rester utilisable si le JavaScript charge mal |
| E-mails | SMTP de la messagerie de l'hébergement, envoyés par lots via la file `database` | Aucun service payant ; respect de la limite d'envoi |
| Tâches planifiées | Une seule tâche cron chaque minute : `php artisan schedule:run` | Envoi des e-mails par lots, passage à `actif`, rappels, archivage des demandes |
| Double vérification | Bibliothèque libre TOTP (par exemple `pragmarx/google2fa`) et QR code généré localement (par exemple `bacon/bacon-qr-code`) | Gratuit, aucun appel extérieur |
| Export Excel | CSV en UTF-8 (lisible par Excel), ou `phpoffice/phpspreadsheet` | Gratuit |
| Reçus | Page HTML imprimable (CSS d'impression) | Pas de générateur PDF payant |
| Tests | PHPUnit ou Pest, base SQLite en mémoire | Rapides, sans serveur |
| Polices | Inter et Manrope hébergées sur le site (fichiers libres) | Pas de dépendance à un service extérieur en production |

Toutes les bibliothèques doivent être libres et gratuites. Pas de compilation obligatoire sur le serveur : si des fichiers CSS ou JS sont construits, ils le sont avant le déploiement et versionnés dans le dossier public.

## 5.2 Organisation du code (indicative)

```
app/
  Domain/            règles de gestion pures (calcul des frais, carence, appels, affectation, éligibilité)
  Models/            modèles Eloquent
  Http/Controllers/  Public/, Adherent/, Gestion/
  Policies/          droits par rôle
  Jobs/              envoi d'e-mails, messages automatiques
  Console/           tâches planifiées
resources/views/     layouts (public, adhérent, gestion), composants (carte, tableau-cartes, champ, bouton)
database/migrations, seeders (données fictives)
tests/Unit/Domain    un test par règle R1 à R13 et par cas A à Q
tests/Feature        parcours et droits par rôle
docs/                ce dossier
```

Les règles de gestion vivent dans `app/Domain`, sans dépendre des contrôleurs, pour être testées directement avec les cas chiffrés.

## 5.3 Environnements

- **Local** : base SQLite ou MySQL, e-mails dans le journal (`MAIL_MAILER=log`), données fictives générées par les seeders.
- **Recette** (facultatif, sur un sous-domaine du même hébergement) : données fictives, accès protégé.
- **Production** : seulement après accord écrit du porteur du projet.

## 5.4 Déploiement sur un hébergement mutualisé

1. Vérifier PHP 8.2+, les extensions (`pdo_mysql`, `mbstring`, `openssl`, `zip` pour la reprise des données, `intl`, `gd`, `sodium` si possible), MySQL/MariaDB, l'accès SSH ou le gestionnaire de fichiers, le cron.
2. Faire pointer le domaine (ou sous-domaine) vers le dossier `public/` de l'application ; si impossible, appliquer la méthode documentée pour un dossier racine imposé.
3. Activer HTTPS avec le certificat gratuit proposé par l'hébergeur (Let's Encrypt ou AutoSSL).
4. Créer la base et l'utilisateur, renseigner `.env` (jamais versionné), générer la clé de l'application.
5. Lancer les migrations ; créer le premier compte administrateur par une commande (`php artisan mcsd:create-admin`), qui impose l'activation de la double vérification à la première connexion.
6. Ajouter la tâche cron : `* * * * * php /chemin/artisan schedule:run >> /dev/null 2>&1`.
7. Configurer le SMTP de la messagerie de l'hébergement avec une adresse au nom de domaine de la mutuelle ; vérifier SPF et DKIM dans la zone DNS si l'hébergeur le permet, pour éviter le courrier indésirable.
8. Régler le nombre d'e-mails envoyés par lot et par heure selon la limite de l'offre (paramètre).
9. Mettre en place une sauvegarde quotidienne de la base (tâche planifiée `mysqldump` compressé, ou sauvegarde de l'hébergeur), avec conservation de 30 jours et une copie téléchargée régulièrement par l'administrateur.

Un guide `docs/deploiement.md` pas à pas, écrit pour une personne non informaticienne, fait partie du lot 9.

## 5.5 Performance et accessibilité

- Pages de moins de 200 Ko hors images ; images redimensionnées et compressées.
- Fonctionne sur un téléphone Android d'entrée de gamme avec une connexion 3G.
- Contrastes suffisants, libellés sur tous les champs, navigation au clavier, `lang="fr"`.
- Pagination côté serveur des listes (adhérents, paiements, messages).
