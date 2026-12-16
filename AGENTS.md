# Consignes pour l'agent de développement

Ce fichier s'adresse à l'agent IA (ou au développeur) chargé de construire le site de la **Mutuelle Chrétienne de Solidarité et de Développement (MCSD)**. Lis-le en entier avant d'écrire du code, puis lis les documents dans l'ordre indiqué plus bas.

## 1. Le projet en bref

Un site internet avec base de données pour une mutuelle de solidarité en cas de décès :

- un **site public** (présentation, chiffres clés, contact) avec une **demande d'adhésion en ligne** ;
- un **espace adhérent** en **consultation seule** (personnes déclarées, cotisations, solde, notifications) ;
- un **espace de gestion** (gestionnaire et administrateur principal) qui saisit tout : adhésions, paiements, décès, appels de contribution, messages, paramètres.

La maquette cliquable des 19 écrans est la référence visuelle :
https://claude.ai/artifact/3m5vx8yu9pSzVJRTQSLncy

## 2. Ordre de lecture

1. `docs/01-cahier-des-charges.md` : le besoin, les rôles, le périmètre.
2. `docs/02-regles-de-gestion.md` : les calculs (frais initial, carence, appels, solde) avec des cas chiffrés à reproduire en tests.
3. `docs/03-ecrans.md` : la description des 19 écrans.
4. `docs/04-modele-de-donnees.md` : le schéma de base de données proposé.
5. `docs/05-architecture-technique.md` : la pile technique et l'hébergement.
6. `docs/06-securite.md` : codes PIN, double vérification, droits, journal.
7. `docs/07-plan-de-developpement.md` : les lots de travail, dans l'ordre, avec leurs critères d'acceptation.
8. `docs/08-points-ouverts.md` : les questions pas encore tranchées et l'hypothèse à appliquer en attendant.
9. `maquette/` : le code HTML des 19 écrans (voir `maquette/LISEZMOI.md`).

## 3. Contraintes qui ne se discutent pas

1. **Aucun service payant en dehors de l'hébergement.** Pas de SMS, pas de service d'envoi d'e-mails payant, pas d'API payante, pas de captcha payant. Les e-mails partent par le SMTP de la messagerie fournie avec l'hébergement.
2. **Hébergement mutualisé ordinaire** : la solution doit fonctionner avec PHP, MySQL/MariaDB, une tâche planifiée (cron) et sans serveur dédié. Pas de Docker, Redis, Node ou service permanent en production.
3. **Seul un compte de gestion saisit ou modifie des données.** L'adhérent ne fait que consulter (il peut seulement changer son propre code PIN).
4. **Une adhésion n'existe qu'après validation par un gestionnaire.** Une demande en ligne reste une demande tant qu'elle n'est pas validée.
5. **Téléphone obligatoire, e-mail facultatif.** Les numéros changent souvent : l'identifiant de connexion est le **matricule**, jamais le téléphone. Garder l'historique des numéros.
6. **Code PIN d'au moins 4 chiffres** comme mot de passe, avec les parades décrites dans `docs/06-securite.md`.
7. **Double vérification (TOTP) obligatoire** pour l'administrateur et les gestionnaires, avec une application d'authentification gratuite.
8. **Tous les montants et délais sont des paramètres** avec date d'effet et historique (frais initial, carence, appui, montant par position, délai de paiement). Aucune valeur métier écrite en dur dans le code.
9. **Mobile d'abord** : chaque écran est conçu pour un téléphone de 360 px de large, puis s'adapte à la tablette et à l'ordinateur (barre d'onglets en bas, tableaux en cartes sur petit écran, formulaires en une colonne, zones à toucher d'au moins 44 px, champs en 16 px).
10. **Interface en français**, montants au format `5 000 F` (F CFA, sans décimales), dates au format `jj/mm/aaaa`, fuseau horaire `Africa/Abidjan`.
11. **Données fictives uniquement** pour le développement, les tests et la démonstration. Ne jamais importer de vraies données d'adhérents dans un environnement de test.

## 4. Façon de travailler

- **Avance lot par lot** selon `docs/07-plan-de-developpement.md`. Ne commence un lot qu'une fois le précédent terminé et ses tests au vert.
- **Points ouverts** : applique l'hypothèse indiquée dans `docs/08-points-ouverts.md`, rends-la paramétrable quand c'est possible, et signale-la dans le compte rendu du lot. Ne bloque pas le travail pour une question déjà listée.
- **Question nouvelle** : si une règle métier manque et qu'aucune hypothèse raisonnable n'est sans risque (argent, droits, données personnelles), arrête-toi et pose la question au porteur du projet, avec ta proposition.
- **Tests** : chaque règle de `docs/02-regles-de-gestion.md` a ses tests automatiques, reprenant les cas chiffrés. Les droits d'accès (qui peut voir et modifier quoi) sont testés pour chaque rôle.
- **Traçabilité** : toute création, modification ou suppression faite par un compte de gestion est inscrite au journal (qui, quand, quoi, avant, après).
- **Argent** : les montants sont des entiers (francs CFA). Jamais de nombre à virgule flottante. Un paiement enregistré ne se supprime pas : il s'annule avec un motif, et l'annulation passe au journal.
- **Petits pas** : un commit par fonctionnalité, avec un message clair en français. Pas de grosse réécriture sans le dire.
- **Compte rendu à la fin de chaque lot** : ce qui est fait, comment le tester, les hypothèses appliquées, ce qui reste.

## 5. Ce que tu ne fais pas

- Ajouter un service, une bibliothèque ou un abonnement payant, même avec une offre gratuite limitée qui deviendrait payante.
- Envoyer de vrais e-mails pendant le développement : utilise un journal des e-mails (driver `log`) ou une boîte de test locale.
- Mettre en ligne, toucher à l'hébergement réel ou à des données réelles sans accord écrit du porteur du projet.
- Stocker un code PIN, un secret TOTP ou un code de secours en clair, ou les écrire dans les journaux.
- Changer une règle de calcul sans mettre à jour `docs/02-regles-de-gestion.md` et les tests.

## 6. Définition de « terminé » pour une fonctionnalité

- L'écran correspond à la maquette, sur téléphone (360 px) et sur ordinateur.
- Les droits sont vérifiés côté serveur, pas seulement masqués dans l'interface.
- Les tests automatiques passent, y compris les cas chiffrés concernés.
- Les saisies de gestion sont journalisées.
- Les textes sont en français, sans faute, et les messages d'erreur disent quoi faire.
