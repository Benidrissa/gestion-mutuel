# Site de la Mutuelle Chrétienne de Solidarité et de Développement (MCSD) — description des écrans

> Pour l'agent : les « points à trancher » de la partie 6 sont repris, avec l'hypothèse à appliquer, dans `08-points-ouverts.md`. Les noms entre parenthèses (`Main`, `GestionDeces`…) correspondent aux fichiers de `maquette/`.

*Version 4 — 14 décembre 2026 : tous les écrans conçus d'abord pour le téléphone. (Version 3 : demande d'adhésion en ligne validée par le gestionnaire, téléphone obligatoire, e-mail facultatif. Version 2 : code PIN, e-mail seulement, double vérification pour la gestion.) Accompagne la maquette cliquable « Maquette du site de la mutuelle MCSD ». Toutes les données de la maquette sont fictives.*

## 1. Principes retenus

1. **Trois rôles** : visiteur public (sans compte), adhérent principal (consultation seule), compte de gestion (gestionnaire et administrateur principal).
2. **Demande d'adhésion en ligne** : un visiteur peut remplir une demande ; elle reste en attente et ne devient une adhésion qu'après validation par un gestionnaire.
3. **Seul un compte de gestion saisit ou modifie des informations** : adhésions, personnes déclarées, ayant droit, statuts, décès, paiements, messages, paramètres. L'adhérent ne fait que consulter ; chaque écran adhérent le rappelle.
4. **Code PIN choisi par l'utilisateur** (au moins 4 chiffres) :
   - à la création d'un adhérent, un **e-mail d'activation** lui permet de choisir son code PIN ; sans adresse e-mail, l'administrateur lui remet un **code PIN provisoire** (48 heures), à changer à la première connexion ;
   - **code PIN oublié sans e-mail** : l'administrateur vérifie l'identité (en personne, ou en rappelant l'adhérent à un numéro de sa fiche, avec sa date de naissance et le nom de son ayant droit), puis remet un code provisoire ;
   - en cas d'oubli, l'utilisateur le **réinitialise lui-même** en une étape : un lien reçu par e-mail (30 minutes) ouvre la page du nouveau code PIN ;
   - **l'administrateur peut réinitialiser** le code PIN de tout utilisateur (code provisoire) et débloquer un accès ; le gestionnaire ne voit ni ne choisit jamais un code PIN.
5. **Téléphone obligatoire, e-mail facultatif, numéros qui changent** (parade sans coût) :
   - l'identifiant de connexion est le **matricule**, attribué à la validation : il ne dépend ni du téléphone ni de l'e-mail ;
   - un **second numéro facultatif** (autre numéro ou celui d'un proche) aide à joindre l'adhérent si le premier change ;
   - le **gestionnaire met à jour le numéro** ; la fiche garde l'**historique des numéros** et la date de dernière confirmation ; la recherche trouve aussi un ancien numéro ;
   - les numéros non confirmés depuis 12 mois apparaissent dans « À traiter », pour être vérifiés au prochain passage de l'adhérent.
6. **Aucun service payant en dehors de l'hébergement** : pas de SMS. Tous les e-mails (activation, code PIN, notifications, appels) partent de la **messagerie fournie avec l'hébergement**, par lots.
7. **Double vérification obligatoire pour l'administrateur et les gestionnaires** : code à 6 chiffres d'une application d'authentification gratuite (TOTP), activée à la première connexion, avec 8 codes de secours. L'administrateur peut la réinitialiser si un téléphone est perdu.
8. **Parade sans coût au code PIN court** : blocage 15 minutes après 5 essais erronés, déblocage par l'administrateur après 3 blocages, refus des codes trop simples (0000, 1234, chiffres répétés, date de naissance), e-mail de confirmation après chaque changement, accès adhérent en lecture seule, double vérification pour les comptes qui modifient.
9. **Tous les montants et délais sont des paramètres** (frais initial, carence, appui, montant par position, délai de paiement), avec une date d'effet et un historique.
10. **Une seule page de connexion** ; l'utilisateur est dirigé vers son espace selon son rôle, après la double vérification pour un compte de gestion.
11. **Mobile d'abord** : chaque écran est conçu pour un téléphone d'environ 360 px de large, puis s'élargit pour la tablette (à partir de 760 px) et l'ordinateur (à partir de 1024 px) :
   - **navigation au pouce** : barre d'onglets fixée en bas de l'écran (adhérent : Accueil, Personnes, Cotisations, Messages, Compte ; gestion : Accueil, Adhérents, Demandes, Paiements et un menu « Plus » pour le reste) ; le menu latéral n'apparaît que sur ordinateur ; sur le site public, un bouton « Menu » remplace les liens ;
   - **tableaux en cartes** : sur petit écran, chaque ligne devient une carte avec le libellé de chaque information ; le tableau complet revient à partir de 760 px ;
   - **formulaires en une colonne**, champs de 48 px de haut et texte de 16 px (évite le zoom automatique du téléphone) ; deux colonnes seulement sur grand écran ;
   - **boutons et zones à toucher d'au moins 44 à 48 px**, cases à cocher agrandies ;
   - la maquette montre chaque écran deux fois : pages 1 à 3 en largeur ordinateur, pages 4 à 6 (« Téléphone ») en largeur 390 px.

## 2. Règles de calcul utilisées dans la maquette

| Règle | Valeur actuelle (paramètre) | Exemple dans la maquette |
|---|---|---|
| Frais initial par personne déclarée | 5 000 F | Adhérent principal : 5 000 F ; mère : 5 000 F |
| Frais initial pour toute la famille nucléaire (conjoint(e) + enfants) | 5 000 F pour l'ensemble | Conjoint(e) + 3 enfants : 5 000 F |
| Carence | 2 mois après paiement complet du frais initial | Payé le 15/01/2025 → actif le 15/03/2025 |
| Appui en cas de décès d'une personne déclarée | 500 000 F | Versé à l'adhérent principal, ou à son ayant droit s'il est lui-même décédé |
| Contribution par appel | positions déclarées × montant par position | 6 positions × 1 000 F = 6 000 F |
| Délai pour payer une contribution | 18 jours après le lancement de l'appel | Lancé le 02/12/2026 → date limite 20/12/2026 |
| Solde | paiements − sommes dues | Négatif = reste à payer (arriérés ou appel en cours) ; positif = avance |

Règle d'affectation proposée pour un paiement : il règle d'abord les arriérés les plus anciens, puis l'appel en cours ; le surplus devient une avance déduite du prochain appel.

## 3. Écrans du visiteur public

### 3.1 Accueil public (`Main`)
- **Rôle** : tout visiteur, sans connexion.
- **Contenu** :
  - **logo et slogan** (« Ensemble, allons plus loin. ») en haut de la page ; l'emblème est aussi dans l'en-tête de toutes les pages et sur les reçus, le slogan dans le pied de page du site public (16/12/2026) ;
  - **projecteur** (21/12/2026, en continu depuis le 22/12/2026) : un rond de lumière balaie le surtitre, le nom de la mutuelle, le slogan et le texte d'accroche en descendant, puis en remontant, et prend tour à tour les couleurs du logo (rouge, orange, bleu, turquoise) ; les lettres du nom et du texte d'accroche prennent la couleur du rond quand il les éclaire ; le surtitre, le slogan, le logo et les boutons gardent la leur. Il continue tant que cette zone est à l'écran, s'éteint dès qu'elle en sort et repart quand elle revient, sans bouton. Sans JavaScript, il passe une seule fois, en moins de cinq secondes. Rien ne bouge si l'appareil demande moins d'animations ;
  - présentation de la mutuelle et « Comment fonctionne la mutuelle » (adhésion, carence, solidarité), avec les valeurs des paramètres en vigueur ;
  - **chiffres clés calculés automatiquement** : personnes déclarées, adhérents principaux, cas de deuil assistés, montant total décaissé ; une icône et une couleur du logo par chiffre ; l'administrateur peut saisir la valeur de l'un ou l'autre (voir 5.9). Sous le titre : « Calculés automatiquement à partir de la base de données. », ou « Tenus à jour par la mutuelle. » dès qu'un chiffre est saisi ;
  - **notre histoire** (frise chronologique), **nos objectifs** (une illustration par objectif, choisie d'après les mots de son titre et de son texte : le deuil, la solidarité, le développement, ou une cible pour tout autre objectif ; 22/12/2026), **membres du bureau** (photo, nom, fonction), **contact** (adresse, téléphone, e-mail, permanence ; une icône et une couleur du logo par coordonnée) ;
  - la frise « Notre histoire » montre **une étape à la fois** (21/12/2026) : la ligne défile et s'arrête à chaque étape, le temps de la lire (4 à 12 secondes selon la longueur du texte), une seule fois jusqu'à la dernière étape et seulement quand la frise est à l'écran. Le visiteur prend la main avec les flèches gauche et droite du clavier, en glissant le doigt, en touchant un point de la ligne ou avec les boutons précédent, pause ou lecture, suivant : la lecture automatique s'arrête alors. Pas de lecture automatique si l'appareil demande moins d'animations. Sans JavaScript, toutes les étapes restent affichées en liste ;
  - **documents de la mutuelle** : une carte par document public (titre, description, bouton « Télécharger » avec le type et la taille), avant le contact ; la section et le lien « Documents » du menu n'apparaissent que s'il y a au moins un document public (voir 5.11) ;
  - boutons « Demander mon adhésion » (en haut et dans l'encadré « Vous souhaitez adhérer ? ») ; le gestionnaire valide, puis l'adhérent reçoit son matricule.
  - La section « Les membres du bureau » a été retirée de la maquette (modification faite directement sur la page) ; le lien « Le bureau » du menu reste à retirer ou à rétablir.
- **Actions** : aller à l'espace membre, naviguer par ancres (histoire, objectifs, bureau, contact).
- **Textes à fournir** : historique, objectifs, noms du bureau, coordonnées (repérés entre crochets dans la maquette).

### 3.2 Demande d'adhésion en ligne (`DemandeAdhesion`)
- **Rôle** : tout visiteur, sans compte.
- **Sections** :
  1. l'adhérent principal : nom*, prénoms*, date de naissance*, sexe*, **téléphone principal*** (le gestionnaire appelle à ce numéro), **second numéro** (facultatif), **e-mail** (facultatif), quartier* ;
  2. les personnes déclarées : famille nucléaire et autres personnes ;
  3. l'ayant droit : nom*, lien*, téléphone ;
  4. envoi : question anti-robot simple, bouton « Envoyer ma demande ».
- **À côté** : estimation du frais initial ; exemple de confirmation avec la référence de la demande (DA-…) et les étapes suivantes (appel du gestionnaire, paiement du frais initial, validation, remise du matricule).
- **Sans coût** : pas de captcha payant ; au plus 3 demandes par numéro et par jour.

### 3.3 Connexion (`Connexion`)
- **Rôle** : adhérents et comptes de gestion.
- **Champs** : matricule ou e-mail (le matricule ne change pas avec le numéro), code PIN (clavier numérique, au moins 4 chiffres), case « Rester connecté sur cet appareil », cochée par défaut, à décocher sur un appareil partagé.
- **Appareil mémorisé** (21/12/2026) : case cochée, le code PIN (et le code de double vérification pour la gestion) n'est demandé qu'à la première connexion sur l'appareil ; « Se déconnecter » fait oublier l'appareil. Détail dans `06-securite.md`, 6.1.
- **Actions** : se connecter ; lien « Code PIN oublié ? » ; rappel pour une première connexion (e-mail d'activation ou code provisoire).
- **Sécurité** : après 5 essais erronés, accès bloqué 15 minutes.
- Un compte de gestion passe ensuite par l'écran de double vérification.
- L'encadré « Accès de démonstration » existe seulement dans la maquette.

### 3.4 Double vérification (`ConnexionOTP`) — administrateur et gestionnaires
- **Connexion sur un appareil qui n'est pas mémorisé** : saisir le code à 6 chiffres de l'application d'authentification ; en cas de téléphone perdu, un code de secours, ou une réinitialisation par l'administrateur.
- **Première connexion (activation obligatoire)** : installer une application d'authentification gratuite compatible TOTP, scanner le QR code (ou saisir la clé), confirmer avec un code, noter les 8 codes de secours.
- Aucun SMS : le code est calculé par l'application, sans frais.

### 3.5 Code PIN oublié (`MotDePasseOublie`)
- **Rôle** : tout utilisateur ayant un compte. Processus simplifié, l'adhérent n'ayant qu'un accès en lecture.
- **Étapes** :
  1. saisir le matricule ou l'e-mail → un lien valable 30 minutes est envoyé à l'adresse enregistrée ;
  2. depuis le lien, choisir et confirmer le nouveau code PIN (au moins 4 chiffres, pas de suite simple ni de date de naissance, différent de l'ancien).
- **Sans adresse e-mail** : l'adhérent passe voir ou appelle l'administrateur, qui vérifie son identité (en personne, ou en le rappelant à un numéro de sa fiche, avec sa date de naissance et le nom de son ayant droit), puis lui remet un code PIN provisoire (48 heures), changé à la connexion suivante.
- Les comptes de gestion utilisent le même lien ; la double vérification reste demandée ensuite.
- Un e-mail confirme chaque changement de code PIN.

## 4. Écrans de l'adhérent principal (consultation seule)

Menu commun : Tableau de bord, Mes personnes déclarées, Mes cotisations, Notifications (avec le nombre de non lus), Mon compte, Se déconnecter.

### 4.1 Tableau de bord (`AdherentAccueil`)
- **Bandeau de contribution attendue** : montant restant, date limite, jours restants, détail du calcul (positions × montant, avance déduite).
- **Indicateurs** : solde, contribution en cours, avance déduite, arriérés.
- **Mon adhésion** : statut, nombre de positions, fin de carence, ayant droit.
- **Dernières notifications** (3) et « Comment payer ? ».
- **Documents de la mutuelle** (s'il y en a) : documents publics et documents réservés aux adhérents (mention « réservé aux adhérents »), un lien de téléchargement par ligne.

### 4.2 Mes personnes déclarées (`AdherentPersonnes`)
- Tableau des positions : nom, lien (adhérent principal, conjoint(e), enfant, autre), date de déclaration, statut.
- Ayant droit : nom, lien, téléphone (masqué en partie).
- Détail du frais initial payé.
- Rappel : toute modification passe par le gestionnaire.

### 4.3 Mes cotisations (`AdherentCotisations`)
- Indicateurs : solde actuel, arriérés, avance disponible.
- Tableau des appels de contribution : référence, date de lancement, date limite, dû, payé, reste, statut.
- Relevé de compte : date, opération, débit, crédit, solde après opération.

### 4.4 Notifications (`AdherentNotifications`)
- Liste des messages personnels (non lus mis en avant) : appel lancé, rappel avant échéance, paiement reçu, retard, messages du bureau.
- Les mêmes messages sont aussi envoyés par e-mail si une adresse est enregistrée.
- Action : tout marquer comme lu.

### 4.5 Mon compte (`AdherentCompte`)
- Informations personnelles en lecture seule (correction via le gestionnaire) : identifiant de connexion (matricule), téléphone principal, second numéro, e-mail ; rappel de prévenir le gestionnaire en cas de changement de numéro.
- Changer mon code PIN : code actuel, nouveau, confirmation ; lien « Code PIN actuel oublié ? ».

## 5. Écrans du compte de gestion

Menu commun : Tableau de bord, Adhérents, Demandes en ligne (avec le nombre à traiter), Nouvelle adhésion, Décès et appels, Paiements, Communications, Paramètres.

Fil d'Ariane en haut de chaque page, sauf sur la page d'accueil (demande du porteur du projet, 16/12/2026) : « Accueil › rubrique du menu › page », par exemple « Accueil › Adhérents › *nom de l'adhérent* › Modifier la fiche ». « Accueil » mène au tableau de bord, ou à la liste des adhérents pour l'administrateur (qui n'a pas de tableau de bord) ; la page en cours n'est pas un lien. Il remplace les liens « ← Retour » des pages de détail (fiche, modification de la fiche, reçu, document).

### 5.1 Tableau de bord (`GestionAccueil`)
- Indicateurs : adhérents principaux (dont actifs), personnes déclarées, cas de deuil assistés et montant versé, arriérés cumulés.
- Appel en cours : barre de progression (montant collecté / attendu, adhérents à jour / restants, date limite).
- **À traiter** : demandes d'adhésion en ligne à examiner, numéros non confirmés depuis 12 mois, adhésions en attente du frais initial, carences qui se terminent, adhérents en arriérés, adhérents n'ayant pas payé l'appel en cours.
- Dernières opérations avec l'auteur de chaque saisie (traçabilité).
- Actions rapides : nouvelle adhésion, enregistrer un paiement.

### 5.2 Adhérents (`GestionAdherents`)
- Recherche par nom, matricule ou téléphone (actuel ou ancien).
- Filtres par statut : actifs, en carence, frais initial dû, en retard, décédés, partis.
- Tableau : matricule, adhérent principal, positions, statut, solde, fin de carence. Le nom ouvre la fiche.
- Actions : nouvelle adhésion, export Excel.

### 5.3 Demandes d'adhésion en ligne (`GestionDemandes`)
- Filtres : à traiter, nouvelles, à compléter, validées, refusées.
- Tableau : référence, demandeur, téléphone, positions, date de réception, statut.
- **Examen d'une demande** : informations saisies, personnes déclarées, ayant droit, frais initial estimé, contrôle des doublons (même numéro actuel ou ancien, même nom et date de naissance).
- **Vérifications** : numéro appelé et confirmé, identité et liens vérifiés, second numéro ou e-mail demandé, frais initial reçu.
- **Actions** :
  - **Valider** : ouvre la fiche d'adhésion pré-remplie et attribue le matricule ;
  - **Demander un complément** : note de ce qui manque, demandeur prévenu par appel ou par e-mail ; statut « À compléter » ;
  - **Refuser** : motif (doublon, informations invérifiables, demande non sérieuse, autre) et commentaire interne.

### 5.4 Fiche adhérent (`GestionFicheAdherent`)
- En-tête : nom, matricule, date d'adhésion, positions ; boutons Enregistrer un paiement, Envoyer un message, Modifier la fiche.
- Indicateurs : statut, solde, arriérés, avance.
- Personnes déclarées avec action « Déclarer un décès » sur chaque ligne.
- Mouvements du compte.
- **Changer le statut** : Actif, Décédé, Parti, Suspendu ; date d'effet ; motif. Si l'adhérent principal décède, rappel de l'ayant droit bénéficiaire.
- **Téléphones** : numéro principal (avec date de dernière confirmation), second numéro ; « Mettre à jour le numéro », « Marquer comme confirmé » ; historique des numéros (date, ancien → nouveau, saisi par).
- Ayant droit (modifiable).
- **Accès en ligne** : renvoyer l'e-mail d'activation, débloquer l'accès ; **réinitialiser le code PIN** (administrateur seulement, après vérification de l'identité : code provisoire de 48 heures, envoyé par e-mail ou remis en main propre).

### 5.5 Nouvelle adhésion (`GestionNouvelleAdhesion`)
Fiche d'adhésion en 6 sections, remplie avec l'adhérent ou reprise d'une demande en ligne validée :
1. **Adhérent principal** : nom, prénoms, date de naissance, sexe, **téléphone principal (obligatoire)**, second numéro (facultatif), e-mail (facultatif : notifications et lien du code PIN), adresse ou quartier, date d'adhésion.
2. **Famille nucléaire** (case à cocher) : conjoint(e) et enfants (nom, lien, date de naissance, sexe) ; 5 000 F pour l'ensemble.
3. **Autres personnes rattachées** : nom, lien, date de naissance ; 5 000 F chacune.
4. **Ayant droit** : nom, lien, téléphone.
5. **Frais initial et carence** : récapitulatif calculé (positions, montants, total), montant reçu, mode de paiement, dates de début et de fin de carence.
6. **Accès à l'espace membre** : matricule attribué (identifiant de connexion), envoi de l'e-mail d'activation si une adresse est saisie, ou code PIN provisoire généré par l'administrateur pour un adhérent sans e-mail.
- Actions : enregistrer comme brouillon, enregistrer l'adhésion.

### 5.6 Décès et appels de contribution (`GestionDeces`)
- **Déclarer un décès** : adhérent principal, personne décédée (parmi ses positions), date, justificatif ; vérification automatique de l'éligibilité (actif, carence terminée, personne déclarée, pas d'arriérés) ; bénéficiaire et montant de l'appui.
- **Lancer l'appel** : montant par position (modifiable dans la maquette pour voir le calcul), positions actives, total attendu, exemple pour un adhérent, date limite = lancement + 18 jours, envoi des messages personnels dans l'espace membre et par e-mail.
- Historique des appels : référence, décès concerné, montant par position, date limite, taux collecté, statut.

### 5.7 Paiements (`GestionPaiements`)
- Formulaire : adhérent, objet (contribution, arriérés, frais initial, avance), montant, mode (espèces, mobile money, virement), date, référence de reçu.
- Effet sur le compte : solde avant, paiement, solde après ; notification « Paiement reçu » envoyée à l'adhérent.
- Actions : enregistrer, imprimer un reçu.
- Derniers paiements.

### 5.8 Communications (`GestionCommunications`)
- Nouveau message : destinataires (un adhérent, tous les actifs, en retard, n'ayant pas payé l'appel en cours, en carence), canal (espace membre + e-mail, ou espace membre seulement ; e-mails envoyés par lots depuis la messagerie de l'hébergement), objet, message avec champs personnalisés `{nom}`, `{reste_a_payer}`, `{date_limite}`, `{solde}`, `{arrieres}`, `{avance}` ; aperçu pour un adhérent.
- Messages automatiques activables : lancement d'appel, rappel 3 jours avant, retard, paiement reçu, fin de carence, changement de statut.
- Historique des messages envoyés avec taux de lecture.

### 5.9 Paramètres (`GestionParametres`) — administrateur principal
- Règles de la mutuelle : les 6 paramètres du tableau de la partie 2, chacun avec sa valeur, sa date d'effet et un bouton Modifier. Un changement ne touche que les adhésions et appels créés après sa date d'effet.
- Comptes de gestion et rôles : administrateur principal, gestionnaire, consultation (proposition) ; état de la double vérification de chacun ; réinitialisation du code PIN et de la double vérification par l'administrateur.
- **Sécurité des accès** : longueur minimale du code PIN (4), codes interdits, essais avant blocage (5, puis 15 minutes), déblocage par l'administrateur après 3 blocages, durée du lien (30 minutes) et du code provisoire (48 heures), oubli d'un appareil mémorisé après 90 jours sans visite, double vérification obligatoire pour la gestion, envoi des e-mails par la messagerie de l'hébergement, limite des demandes en ligne (3 par numéro et par jour), confirmation des numéros tous les 12 mois.
- Contenu du site public : historique, objectifs, bureau, coordonnées.
- Chiffres clés « Nos actions en chiffres » (dans Contenu du site public) : pour chacun des quatre chiffres, une liste « Valeur affichée » (« Calcul automatique : *valeur calculée* » ou « Valeur saisie ») et un champ « Nombre à afficher » (« Montant à afficher (F) » pour le montant), lu seulement si « Valeur saisie » est choisi ; un seul bouton « Enregistrer les chiffres clés ». Chaque changement passe au journal (`chiffres.modifies`, avant et après).

### 5.10 Reprise des données (`GestionReprise`) — gestionnaire et administrateur principal
Écran ajouté après la maquette (P22), dans le même style ; accès par le menu et par le bouton « Importer (Excel) » de la liste des adhérents. Ouvert aussi à l'administrateur le 16/12/2026 (demande du porteur du projet) ; pour lui, l'entrée du menu est sous « Plus » sur téléphone. La consultation n'y a pas accès.
1. **Remplir le modèle Excel** : bouton de téléchargement. Le classeur a trois feuilles : « Lisez-moi » (marche à suivre, chaque colonne expliquée avec un exemple), « Adhérents » (une ligne par adhérent principal) et « Personnes » (une ligne par personne déclarée, rattachée par le matricule). En-tête figé, colonnes au format texte (le 0 des numéros est gardé), listes déroulantes (sexe, statut, lien) et aide à la saisie sur chaque colonne ; colonnes obligatoires marquées *.
2. **Vérifier le fichier** : dépôt du classeur (.xlsx, 5 Mo et 2 000 lignes par feuille au plus). Rien n'est enregistré à cette étape.
3. **Vérifier le résumé, puis importer** :
   - s'il y a des erreurs : leur nombre, puis un tableau « Problème · Feuille · Ligne » (toutes les erreurs d'une ligne à la fois) ; pas de bouton d'import ;
   - sinon : adhérents à créer par statut, matricules repris ou attribués, personnes déclarées, nombre et total des dettes et des avances d'ouverture, à comparer avec les registres ;
   - « À vérifier » : doublons possibles (téléphone déjà enregistré ou répété, personne déjà déclarée), colonnes ignorées ; ils n'empêchent pas l'import ;
   - boutons « Importer … » (avec confirmation) et « Retirer ce fichier ».
L'import se fait en une fois : tout ou rien, journalisé, impossible à lancer deux fois avec le même fichier. Si les données ont changé depuis la vérification (un matricule saisi entre-temps), rien n'est importé et les erreurs s'affichent.

### 5.11 Documents (`GestionDocuments`) — administrateur principal
Écran ajouté après la maquette (demande du porteur du projet, 16/12/2026), dans le même style ; entrée « Documents » du menu de l'administrateur.
- **Documents déposés** : titre et description, « Qui peut le télécharger » (Site public, Adhérents, Retiré), type et taille du fichier avec son nom d'origine, date de mise à jour, liens « Télécharger » et « Modifier ». Les documents retirés sont en bas de la liste.
- **Ajouter un document** : fichier (PDF, JPG ou PNG, 16 Mo au plus), titre affiché, qui peut le télécharger (tout le monde sur le site public, les adhérents connectés, personne), courte description facultative. Rappel : pas de données personnelles dans un document public.
- **Modifier** (page à part) : mêmes champs ; « Remplacer le fichier » est facultatif. Retirer un document, c'est choisir « Personne » : il n'est plus téléchargeable mais reste dans la liste. Rien n'est supprimé : un fichier remplacé reste sur le serveur et le journal garde son chemin.
- Ajouts et modifications sont inscrits au journal (« Document mis en ligne », « Document modifié »).

## 6. Points à trancher

1. **Rôles de gestion** : le cahier parle d'« administrateur principal » et d'« administrateurs », votre message de « gestionnaire ». La maquette propose : l'administrateur principal gère les paramètres et les comptes de gestion ; le gestionnaire saisit tout le reste. Faut-il un rôle « consultation » (trésorier, commissaire aux comptes) ?
2. **Frais initial de l'adhérent principal** : la maquette compte 5 000 F pour lui **en plus** des 5 000 F de la famille nucléaire (15 000 F pour lui, sa famille et sa mère). Ou bien l'adhérent est-il inclus dans le forfait famille ?
3. **Positions de la famille nucléaire** : pour la contribution, chaque membre de la famille compte-t-il comme une position (hypothèse de la maquette) ou la famille compte-t-elle pour une seule ?
4. **Contribution de l'adhérent endeuillé** : doit-il payer sa part de l'appel lancé pour son propre deuil ?
5. **Décès pendant la carence ou avec des arriérés** : appui refusé, réduit ou différé ?
6. **Retard après les 18 jours** : simple arriéré, pénalité, suspension après un certain nombre d'appels impayés ?
7. **Adhérent parti** : que deviennent ses arriérés ou son avance ? Ses personnes déclarées sortent-elles toutes ?
8. **Décès d'une personne autre que l'adhérent principal** : la position est-elle retirée du calcul des appels suivants (hypothèse de la maquette : oui, statut « Décédé ») ?
9. **Plusieurs décès en même temps** : un appel par décès, ou un appel groupé ?
10. **Ajout de personnes après l'adhésion** : nouveau frais initial et nouvelle carence pour la personne ajoutée seulement ?
11. **Paiement** : uniquement au guichet auprès du gestionnaire, ou aussi paiement en ligne par mobile money (cela changerait l'écran Paiements et l'espace adhérent) ?
12. **Limite d'envoi de la messagerie de l'hébergement** : combien d'e-mails par heure ou par jour l'offre autorise-t-elle ? Un appel envoyé à tous les adhérents doit tenir dans cette limite (envoi par lots), et des e-mails envoyés en nombre peuvent arriver en courrier indésirable : prévoir une adresse d'expéditeur au nom de domaine de la mutuelle.
13. **Adhérents sans e-mail** : ils ne reçoivent que les messages de l'espace membre et passent par l'administrateur pour un code PIN oublié. Est-ce acceptable, ou faut-il un affichage des appels au siège de la mutuelle ?
14. **Informations à collecter** : faut-il une pièce d'identité, une paroisse ou communauté d'appartenance, une photo ? Le règlement intérieur annoncé devrait le préciser.
15. **Contenu public** : textes de l'historique, des objectifs, noms du bureau et coordonnées à fournir.
16. **Longueur du code PIN** : 4 chiffres suffisent avec les parades ci-dessus ; 6 chiffres serait plus sûr pour un coût nul. Faut-il imposer 6 chiffres aux comptes de gestion ?
17. **Identifiant de connexion** : la maquette retient le matricule (ou l'e-mail s'il existe), et non le téléphone, puisque les numéros changent souvent. Le matricule est-il déjà utilisé sur les reçus et cartes de la mutuelle ?
18. **Demandes en ligne** : qui paie le frais initial et où, une fois la demande faite (au siège, par mobile money au gestionnaire) ? Une demande sans réponse est-elle supprimée après un délai (par exemple 30 jours) ?
19. **Vérification d'identité sans e-mail** : les questions retenues (date de naissance, nom de l'ayant droit) conviennent-elles, ou faut-il voir l'adhérent en personne à chaque fois ?

## 7. Suite proposée

1. Valider ou corriger les points de la partie 6, de préférence avec le règlement intérieur.
2. Ajuster la maquette en conséquence.
3. En déduire le modèle de base de données (adhérents, personnes, liens, paiements, appels, paramètres, messages, comptes) pour le cahier des charges final.
