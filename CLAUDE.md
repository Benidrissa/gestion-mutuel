# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Les consignes de l'agent sont dans `AGENTS.md`, importé ci-dessous ; lire ensuite `docs/` dans l'ordre qu'il indique. En cas d'écart, `AGENTS.md` et `docs/` priment sur ce fichier.

@AGENTS.md

## État du dépôt (à mettre à jour après le lot 0)

Pas encore de code : seulement la spécification du site de la mutuelle MCSD (`AGENTS.md`, `docs/`, `maquette/`, `prompt-de-demarrage.md`). Ce fichier remplace le `CLAUDE.md` d'origine du dossier, qui ne faisait que renvoyer vers `AGENTS.md`.

## Déroulement

- Premier échange (`prompt-de-demarrage.md`) : résumé en 10 lignes, points ouverts les plus gênants, questions sur l'hébergement, puis **attendre la réponse avant d'écrire du code**.
- Lots 0 à 9 de `docs/07-plan-de-developpement.md`, dans l'ordre. À la fin de chaque lot : s'arrêter, faire le compte rendu, attendre l'accord du porteur du projet avant le lot suivant.
- Comptes rendus, messages de commit et textes de l'interface en français.

## Commandes

La pile (PHP 8.2+, Laravel 11, MySQL ou MariaDB, tests Pest ou PHPUnit sur SQLite en mémoire) est une proposition à confirmer avec l'hébergement au lot 0. Commandes déjà fixées par la spécification :

- `php artisan schedule:run` : la seule tâche cron (chaque minute). Elle porte l'envoi des e-mails par lots, le passage à `actif`, les rappels et l'archivage des demandes.
- `php artisan mcsd:create-admin` : crée le premier administrateur (à écrire au lot 2).
- `composer audit` : sans alerte avant toute mise en ligne.
- `MAIL_MAILER=log` en local : aucun vrai e-mail pendant le développement.

Remplacer cette section par les vraies commandes (installation, tests, un seul test, construction des fichiers CSS et JS) dès que le lot 0 existe.

## Architecture à retenir

Ce qui suit croise plusieurs documents ; le détail est dans `docs/02-regles-de-gestion.md` (règles R1 à R13, cas chiffrés A à Q), `docs/04-modele-de-donnees.md` (tables) et `docs/06-securite.md`.

**Règles de gestion pures dans `app/Domain`**, sans dépendance aux contrôleurs. Chaque règle et chaque cas chiffré a son test dans `tests/Unit/Domain`, qui reprend son numéro (R4, cas E…) ; les parcours et les droits par rôle vont dans `tests/Feature`. Changer une règle, c'est mettre à jour ensemble `docs/02-regles-de-gestion.md`, le code et les tests.

**Argent : un registre, jamais de solde saisi.**
- `ledger_entries` porte les débits (frais initial, contributions) et les crédits (paiements). Solde = total des crédits − total des débits (R5). Montants en entiers (F CFA), jamais de flottant.
- `allocations` relie chaque crédit aux débits qu'il règle : les plus anciens d'abord (par date limite, puis par date de création) ; le surplus devient une avance, imputée à la prochaine somme due (R6). Arriérés, contribution en cours et frais initial dû se déduisent de ces affectations (R7).
- Un paiement ne se supprime jamais : l'administrateur l'annule avec un motif (mouvement `annulation_paiement`), et il reste visible, barré.

**Paramètres datés.** `settings` garde plusieurs lignes par clé avec `effective_from` ; `Setting::valueAt(clé, date)` renvoie la plus récente sans dépasser la date. La date de référence dépend de la règle :

| Valeur | Date de référence |
|---|---|
| Frais par personne, forfait famille | Date de déclaration de la personne |
| Durée de carence | Jour du paiement complet du frais initial |
| Montant par position (modifiable par l'administrateur au lancement), délai de paiement | Jour du lancement de l'appel |
| Montant de l'appui | Date du décès |

Une modification de paramètre ne change jamais une somme déjà due.

**Cycles de vie.**
- Adhérent : `frais_initial_du` → `en_carence` → `actif` (passage fait par la tâche quotidienne), puis éventuellement `suspendu`, `parti` ou `decede` ; chaque changement est daté, motivé et historisé.
- Personne déclarée : `active`, `decedee` ou `retiree`, avec sa propre carence si elle est ajoutée plus tard (P10). Positions d'un adhérent = ses personnes `active`, lui compris.
- Demande en ligne : `nouvelle` ⇄ `a_completer` → `validee` ou `refusee`, archivée après 30 jours sans action. Seule la validation crée l'adhésion et le matricule `MCSD-NNNN`.
- Appel de contribution (R4) : un par décès ; seuls les adhérents `actif` le jour du lancement paient (positions ce jour-là × montant par position). Un même appel ne peut pas être lancé deux fois (double clic).
- Décès (R8) : quatre conditions d'éligibilité ; s'il en manque une, l'appui est « en attente de décision » et seul l'administrateur peut l'accorder, avec un motif au journal.

**Historique plutôt qu'écrasement**, sans suppression physique : téléphones (la recherche trouve un ancien numéro), ayants droit, statuts, paramètres.

**Rôles et accès.** `adherent` en lecture seule (sauf son propre code PIN) ; `gestionnaire` ; `admin` ; `consultation` en lecture seule (hypothèse P1). Droits vérifiés côté serveur par des politiques Laravel. Double vérification TOTP obligatoire pour les trois rôles de gestion avant toute page de gestion. Identifiant de connexion : matricule ou e-mail, jamais le téléphone. Toute écriture d'un compte de gestion va dans `audit_log` (avant et après en JSON, sans code PIN ni secret).

**E-mails** : jamais envoyés directement. Ils passent par la file `database` et partent par lots sous la limite horaire de l'hébergement (paramètre, 100 par heure par défaut, P12).

**Production** : hébergement mutualisé, PHP + MySQL + un cron. Pas de Docker, Redis, Node ni service permanent ; les fichiers CSS ou JS construits le sont avant le déploiement et versionnés dans `public/`. Aucun script externe (CSP), polices Inter et Manrope servies par le site.

## Interface

- Blade rendu côté serveur, CSS écrit à la main, JavaScript minimal (Alpine.js servi par le site si besoin). Le site reste utilisable si le JavaScript charge mal.
- `maquette/*.dc.html` est une référence (structure, textes, couleurs, règles CSS), pas un gabarit : `support.js`, `<x-dc>` et `<helmet>` appartiennent à l'outil de maquette, et le bandeau « Démonstration » comme l'encadré « Accès de démonstration » ne sont pas à reprendre. Le nom entre parenthèses dans `docs/03-ecrans.md` (par exemple `GestionDeces`) est celui du fichier.
- Couleurs, polices, tailles et points de rupture (760, 900, 1024 px) : `maquette/LISEZMOI.md`.

## Priorité entre documents

- `docs/08-points-ouverts.md` prime sur la partie 6 de `docs/03-ecrans.md` ; `docs/01-cahier-des-charges.md` prime sur `docs/annexe-besoin-initial.md`.
- Quand le bureau tranche un point ouvert, mettre à jour `docs/08-points-ouverts.md`, `docs/02-regles-de-gestion.md` et les tests. Le règlement intérieur, annoncé, ira dans `docs/` et peut changer des règles.
