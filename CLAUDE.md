# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Les consignes de l'agent sont dans `AGENTS.md`, importé ci-dessous ; lire ensuite `docs/` dans l'ordre qu'il indique. En cas d'écart, `AGENTS.md` et `docs/` priment sur ce fichier.

@AGENTS.md

## État du dépôt

Les lots 0 à 9 sont faits : Laravel 13 (PHP 8.3) dans le dépôt, la spécification dans `docs/` et `maquette/`. Une branche `feat/lot-N-…` par lot, chacune issue de la précédente.

## Déroulement

- Premier échange (`prompt-de-demarrage.md`) : résumé en 10 lignes, points ouverts les plus gênants, questions sur l'hébergement, puis **attendre la réponse avant d'écrire du code**.
- Lots 0 à 9 de `docs/07-plan-de-developpement.md`, dans l'ordre. À la fin de chaque lot : s'arrêter, faire le compte rendu, attendre l'accord du porteur du projet avant le lot suivant.
- Comptes rendus, messages de commit et textes de l'interface en français.

## Commandes

PHP n'est pas installé sur la machine : tout passe par le conteneur de développement (`scripts/dev`, PHP 8.3 + Composer). La production reste un hébergement mutualisé sans Docker.

```bash
scripts/dev composer install
cp .env.example .env && touch database/database.sqlite && scripts/dev php artisan key:generate
scripts/dev php artisan migrate:fresh --seed        # données fictives (jamais en production)
scripts/dev php artisan test                        # tous les tests (SQLite en mémoire)
scripts/dev php artisan test --filter=R04AppelTest  # un fichier ; --filter=cas_e pour un test
scripts/dev composer audit
scripts/paquet                                      # archive de déploiement dans build/
deploy/o2switch/publier                             # mise en ligne sur o2switch (accord écrit du porteur du projet)
```

- Tests nommés d'après les règles : `tests/Unit/Domain/R01…R13`, cas A à Q ; parcours et droits par lot : `tests/Feature/LotN…`.
- La suite passe aussi sur MySQL 8 et MariaDB 10.6 (variables `DB_CONNECTION=mysql|mariadb`, `DB_HOST`… passées au conteneur) : la vérifier après toute requête SQL écrite à la main.
- Accès de démonstration après `--seed` : `admin`, `gestionnaire`, `tresorier` / `258036` (double vérification à activer), adhérent `MCSD-0001` / `2580`.
- Une seule tâche cron en production : `php artisan schedule:run` (e-mails par lots, messages programmés, `mcsd:taches-quotidiennes`, `mcsd:sauvegarder`). Autres commandes : `mcsd:create-admin`, `mcsd:reset-2fa`, `mcsd:restaurer`, `mcsd:importer`.
- Pas de serveur de développement lancé en tâche de fond : pour voir un écran, un test qui rend la page suffit.
- Déploiement pas à pas : `docs/deploiement.md` ; hébergement réel (o2switch, `mutuellemcsd.org`) : `deploy/o2switch/README.md` ; revue de sécurité : `docs/revue-securite.md`.

### Où est le code

- `app/Domain` : règles pures (frais, carence, positions, affectation, éligibilité, code PIN). `app/Services` : actions métier en base (transactions, journal, messages automatiques). Les contrôleurs ne font que valider et appeler un service.
- `app/Support/Journal` + trait `Journalise` : toute écriture d'un modèle journalisé par un compte de gestion, ou dans `Journal::avec(…)`, est inscrite au journal.
- Vues Blade (`resources/views`), CSS écrit à la main (`public/css/app.css`), JavaScript minimal sans compilation (`public/js/app.js`). CSP stricte : aucun script ni style en ligne.
- Tableaux : liste de cartes quand le bloc fait moins de 600 px (requêtes de conteneur), repli sur 760 px d'écran.

## Architecture à retenir

Ce qui suit croise plusieurs documents ; le détail est dans `docs/02-regles-de-gestion.md` (règles R1 à R13, cas chiffrés A à Q), `docs/04-modele-de-donnees.md` (tables) et `docs/06-securite.md`.

**Règles de gestion pures dans `app/Domain`**, sans dépendance aux contrôleurs. Chaque règle et chaque cas chiffré a son test dans `tests/Unit/Domain`, qui reprend son numéro (R4, cas E…) ; les parcours et les droits par rôle vont dans `tests/Feature`. Changer une règle, c'est mettre à jour ensemble `docs/02-regles-de-gestion.md`, le code et les tests.

**Argent : un registre, jamais de solde saisi.**
- `ledger_entries` porte les débits (frais initial, contributions) et les crédits (paiements). Solde = total des crédits − total des débits (R5). Montants en entiers (F CFA), jamais de flottant.
- `allocations` relie chaque crédit aux débits qu'il règle : les plus anciens d'abord (par date limite, puis par date de création) ; le surplus devient une avance, imputée à la prochaine somme due (R6). Arriérés, contribution en cours et frais initial dû se déduisent de ces affectations (R7).
- Un paiement ne se supprime jamais : le gestionnaire l'annule avec un motif (mouvement `annulation_paiement`), et il reste visible, barré.

**Paramètres datés.** `settings` garde plusieurs lignes par clé avec `effective_from` ; `Setting::valueAt(clé, date)` renvoie la plus récente sans dépasser la date. La date de référence dépend de la règle :

| Valeur | Date de référence |
|---|---|
| Frais par personne, forfait famille | Date de déclaration de la personne |
| Durée de carence | Jour du paiement complet du frais initial |
| Montant par position (modifiable par le gestionnaire au lancement), délai de paiement | Jour du lancement de l'appel |
| Montant de l'appui | Date du décès |

Une modification de paramètre ne change jamais une somme déjà due.

**Cycles de vie.**
- Adhérent : `frais_initial_du` → `en_carence` → `actif` (passage fait par la tâche quotidienne), puis éventuellement `suspendu`, `parti` ou `decede` ; chaque changement est daté, motivé et historisé.
- Personne déclarée : `active`, `decedee` ou `retiree`, avec sa propre carence si elle est ajoutée plus tard (P10). Positions d'un adhérent = ses personnes `active`, lui compris.
- Demande en ligne : `nouvelle` ⇄ `a_completer` → `validee` ou `refusee`, archivée après 30 jours sans action. Seule la validation crée l'adhésion et le matricule `MCSD-NNNN`.
- Appel de contribution (R4) : un par décès ; seuls les adhérents `actif` le jour du lancement paient (positions ce jour-là × montant par position). Un même appel ne peut pas être lancé deux fois (double clic).
- Décès (R8) : quatre conditions d'éligibilité ; s'il en manque une, l'appui est « en attente de décision » et seul le gestionnaire peut l'accorder, avec un motif au journal.

**Historique plutôt qu'écrasement**, sans suppression physique : téléphones (la recherche trouve un ancien numéro), ayants droit, statuts, paramètres.

**Rôles et accès** (`docs/01`, 1.3 ; abilities dans `AppServiceProvider`). `adherent` en lecture seule (sauf son propre code PIN). `gestionnaire` : seul à faire les opérations (`operations.saisir` : demandes, adhésions, paiements et annulations, décès et appui hors règle, appels, messages). `admin` : aucun accès aux opérations, arrive sur la liste des adhérents ; seul pour paramètres, comptes, journal, export, sauvegardes, documents à télécharger. Les deux : fiche adhérent, code provisoire, déblocage (`fiche.saisir`), reprise des données (`donnees.importer`). `consultation` : opérations et fiches en lecture (P1). Droits vérifiés côté serveur par des politiques Laravel. Double vérification TOTP obligatoire pour les trois rôles de gestion avant toute page de gestion. Code PIN et TOTP ne sont demandés qu'à la première connexion sur un appareil : `AppareilService` et le middleware `ReconnaitreAppareil` mémorisent l'appareil (`known_devices`) et rouvrent la session ; il est oublié à la déconnexion, après le délai sans visite, et dès que le code PIN, le TOTP ou l'état du compte change (`User::booted`). Identifiant de connexion : matricule ou e-mail, jamais le téléphone. Toute écriture d'un compte de gestion va dans `audit_log` (avant et après en JSON, sans code PIN ni secret).

**E-mails** : jamais envoyés directement. Ils passent par la file `database` et partent par lots sous la limite horaire de l'hébergement (paramètre, 100 par heure par défaut, P12).

**Production** : hébergement mutualisé, PHP + MySQL + un cron. Pas de Docker, Redis, Node ni service permanent ; les fichiers CSS ou JS construits le sont avant le déploiement et versionnés dans `public/`. Aucun script externe (CSP), polices Inter et Manrope servies par le site.

## Interface

- Blade rendu côté serveur, CSS écrit à la main, JavaScript minimal (Alpine.js servi par le site si besoin). Le site reste utilisable si le JavaScript charge mal.
- `maquette/*.dc.html` est une référence (structure, textes, couleurs, règles CSS), pas un gabarit : `support.js`, `<x-dc>` et `<helmet>` appartiennent à l'outil de maquette, et le bandeau « Démonstration » comme l'encadré « Accès de démonstration » ne sont pas à reprendre. Le nom entre parenthèses dans `docs/03-ecrans.md` (par exemple `GestionDeces`) est celui du fichier.
- Couleurs, polices, tailles et points de rupture (760, 900, 1024 px) : `maquette/LISEZMOI.md`.

## Priorité entre documents

- `docs/08-points-ouverts.md` prime sur la partie 6 de `docs/03-ecrans.md` ; `docs/01-cahier-des-charges.md` prime sur `docs/annexe-besoin-initial.md`.
- Quand le bureau tranche un point ouvert, mettre à jour `docs/08-points-ouverts.md`, `docs/02-regles-de-gestion.md` et les tests. Le règlement intérieur, annoncé, ira dans `docs/` et peut changer des règles.
