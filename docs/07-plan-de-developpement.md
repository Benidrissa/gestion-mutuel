# 7. Plan de développement

Dix lots, à faire dans l'ordre. Chaque lot se termine par des tests au vert et un compte rendu (voir `AGENTS.md`, section 4). Les écrans cités renvoient à `03-ecrans.md` et à la maquette.

## Lot 0 — Socle

**But** : un projet qui démarre, avec la mise en page mobile d'abord et les bases communes.

- Vérifier la compatibilité avec l'hébergement (voir `05-architecture-technique.md`, 5.4) et noter les écarts.
- Créer le projet, la configuration (`fr`, `Africa/Abidjan`, format `5 000 F`, dates `jj/mm/aaaa`).
- Trois gabarits : public (en-tête, bouton « Menu » sur téléphone), adhérent et gestion (barre d'onglets en bas sur téléphone, menu latéral sur ordinateur).
- Composants : bouton, champ, liste déroulante, case à cocher, carte, indicateur, badge de statut, tableau qui devient une liste de cartes sous 760 px, message d'alerte.
- Table `settings` avec date d'effet et lecture « valeur à une date » ; valeurs initiales de R12.
- Table `audit_log` et enregistrement automatique des saisies.
- Seeders de données fictives (une trentaine d'adhérents, statuts variés).

**Critères d'acceptation**
- Les gabarits s'affichent sans défilement horizontal à 360 px, 768 px et 1280 px.
- `Setting::valueAt('frais_par_personne', '2027-05-31')` renvoie la bonne valeur (cas K).
- Une modification faite par un compte de gestion apparaît au journal avec l'avant et l'après.

## Lot 1 — Site public et demande d'adhésion en ligne

Écrans : `Main`, `DemandeAdhesion`.

- Accueil avec les paramètres en vigueur et les chiffres clés calculés (R9).
- Textes du site lus dans `site_contents` (valeurs fictives entre crochets en attendant les vrais textes).
- Formulaire de demande (R11) : téléphone obligatoire et normalisé, e-mail facultatif, personnes déclarées, ayant droit, estimation du frais initial (R2), question anti-robot, page de confirmation avec la référence `DA-…`.

**Critères d'acceptation**
- Cas P et Q passent.
- L'estimation du frais initial du cas A affiche 15 000 F.
- Un e-mail d'accusé de réception part si une adresse est saisie (file d'envoi).

## Lot 2 — Authentification

Écrans : `Connexion`, `ConnexionOTP`, `MotDePasseOublie`, partie « code PIN » de `AdherentCompte`.

- Connexion par matricule ou e-mail et code PIN ; blocages (6.1).
- Activation du compte par lien (choix du premier code PIN) ; code provisoire de 48 heures.
- Double vérification TOTP obligatoire pour la gestion, codes de secours.
- Code PIN oublié par e-mail ; changement du code PIN depuis l'espace adhérent.
- Commande `mcsd:create-admin`.

**Critères d'acceptation**
- 5 erreurs bloquent 15 minutes ; 3 blocages exigent l'administrateur.
- Les codes interdits sont refusés avec un message clair.
- Un gestionnaire sans double vérification activée ne peut ouvrir aucune page de gestion.
- Aucun code PIN, secret ou jeton n'apparaît en clair en base ni dans les journaux.

## Lot 3 — Adhésions et fiche adhérent

Écrans : `GestionDemandes`, `GestionNouvelleAdhesion`, `GestionAdherents`, `GestionFicheAdherent`.

- Examen des demandes : doublons, vérifications, valider / demander un complément / refuser.
- Nouvelle adhésion en 6 sections, pré-remplie depuis une demande validée ; attribution du matricule (R13) ; création des sommes dues du frais initial (R2) ; accès en ligne (lien d'activation ou code provisoire).
- Liste des adhérents : recherche par nom, matricule, numéro actuel ou ancien ; filtres par statut ; pagination ; export CSV.
- Fiche : personnes, ayant droit avec historique, téléphones avec historique et confirmation, changement de statut (R10), ajout de personnes (R2, R3).

**Critères d'acceptation**
- Cas A et Q passent.
- Changer un numéro garde l'ancien dans l'historique et la recherche le retrouve.
- Le gestionnaire ne peut pas modifier les paramètres ; l'adhérent ne peut rien modifier.

## Lot 4 — Paiements et comptes

Écran : `GestionPaiements`, onglet mouvements de la fiche.

- Registre des mouvements, solde (R5), affectation (R6), arriérés et contribution en cours (R7).
- Enregistrement d'un paiement avec aperçu du solde avant et après ; numéro de reçu ; reçu imprimable.
- Annulation d'un paiement (administrateur, motif obligatoire).
- Passage automatique `frais_initial_du` → `en_carence` → `actif` (R3), par la tâche quotidienne.

**Critères d'acceptation**
- Cas B, C, D, G, H, I passent.
- Un paiement annulé reste visible, barré, avec son motif.

## Lot 5 — Décès et appels de contribution

Écran : `GestionDeces`.

- Déclaration d'un décès, calcul d'éligibilité (R8), décision de l'administrateur hors règle, bénéficiaire (R9), enregistrement du versement.
- Lancement d'un appel (R4) : montant proposé, aperçu du total et d'un exemple, création des sommes dues pour chaque adhérent concerné, messages personnels.
- Historique des appels avec taux de collecte ; clôture d'un appel.

**Critères d'acceptation**
- Cas E, F, J, L, M, N, O passent.
- Lancer deux fois le même appel est impossible (protection contre le double clic).

## Lot 6 — Communications

Écran : `GestionCommunications`, `AdherentNotifications`.

- Messages avec champs personnalisés `{nom}`, `{reste_a_payer}`, `{date_limite}`, `{solde}`, `{arrieres}`, `{avance}` ; aperçu pour un adhérent.
- Cibles : un adhérent, tous les actifs, en retard, n'ayant pas payé l'appel en cours, en carence.
- Messages automatiques activables : lancement d'appel, rappel [3] jours avant l'échéance, retard, paiement reçu, fin de carence, changement de statut.
- File d'envoi des e-mails par lots selon la limite de l'hébergement ; nouvel essai en cas d'échec ; suivi « envoyé / échec / sans e-mail ».

**Critères d'acceptation**
- Un message à 500 destinataires respecte la limite par heure paramétrée.
- Un adhérent sans e-mail reçoit le message dans son espace seulement.

## Lot 7 — Espace adhérent

Écrans : `AdherentAccueil`, `AdherentPersonnes`, `AdherentCotisations`, `AdherentNotifications`, `AdherentCompte`.

- Toutes les données en lecture seule ; numéros en partie masqués.
- Bandeau de contribution attendue avec le détail du calcul.

**Critères d'acceptation**
- Un adhérent ne peut pas voir les données d'un autre, même en modifiant l'adresse.
- Les montants affichés sont identiques à ceux de la fiche côté gestion.

## Lot 8 — Tableaux de bord et paramètres

Écrans : `GestionAccueil`, `GestionParametres`.

- Indicateurs, appel en cours, liste « À traiter », dernières opérations.
- Paramètres avec date d'effet et historique ; comptes de gestion et rôles ; réglages de sécurité ; contenu du site public.

**Critères d'acceptation**
- Changer un paramètre avec une date d'effet future ne change rien avant cette date (cas J, K).
- La liste « À traiter » contient les numéros non confirmés depuis [12] mois.

## Lot 9 — Mise en ligne

- Guide `docs/deploiement.md` pas à pas, pour une personne non informaticienne.
- Sauvegarde quotidienne et procédure de restauration testée.
- Revue de sécurité (`06-securite.md`, section par section) et `composer audit`.
- Recette avec le porteur du projet sur des données fictives.

**Critères d'acceptation**
- Restauration d'une sauvegarde réussie sur une base vide.
- Liste de contrôle de sécurité entièrement cochée.
- Accord écrit du porteur du projet avant toute mise en production.
