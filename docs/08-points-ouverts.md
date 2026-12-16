# 8. Points ouverts et hypothèses à appliquer

Ces questions attendent une décision du bureau de la mutuelle (de préférence avec le règlement intérieur). En attendant, l'agent applique l'**hypothèse** indiquée, la rend paramétrable quand c'est possible, et la signale dans ses comptes rendus. Quand une décision tombe, mettre à jour ce fichier, `02-regles-de-gestion.md` et les tests.

| N° | Question | Hypothèse à appliquer | Paramétrable ? |
|---|---|---|---|
| P1 | Rôles de gestion : faut-il un rôle « consultation » ? | Oui : rôle `consultation` en lecture seule, en plus de `admin` et `gestionnaire` | — |
| P2 | Frais initial de l'adhérent principal : en plus du forfait famille ou inclus ? | En plus (cas A : 15 000 F) | Oui (« adhérent inclus dans le forfait famille », non par défaut) |
| P3 | Positions de la famille nucléaire : une par membre ou une pour la famille ? | Une par membre | Oui |
| P4 | L'adhérent endeuillé paie-t-il l'appel lancé pour son propre deuil ? | Oui | Oui (« exempter l'adhérent endeuillé », non par défaut) |
| P5 | Décès pendant la carence ou avec des arriérés | Appui « en attente de décision » ; le gestionnaire peut l'accorder avec motif (décision du 15/12/2026) | — |
| P6 | Retard après les 18 jours : pénalité, suspension ? | Aucune pénalité ; simple signalement et message de retard | Prévoir un paramètre « suspension après N appels impayés », désactivé |
| P7 | Adhérent parti : arriérés, avance, personnes ? | Arriérés toujours dus ; avance signalée pour remboursement manuel ; ses personnes sortent toutes | — |
| P8 | Décès d'une personne autre que l'adhérent : position retirée des appels suivants ? | Oui | — |
| P9 | Plusieurs décès en même temps : un appel par décès ou groupé ? | Un appel par décès | — |
| P10 | Ajout de personnes après l'adhésion | Frais et carence propres à la personne ajoutée (détail en R2 et R3) | — |
| P11 | Paiement en ligne par mobile money ? | Non pour la première version : paiements saisis par le gestionnaire (mode « mobile money » noté sur le reçu) | — |
| P12 | Limite d'envoi de la messagerie de l'hébergement | Paramètres « e-mails par lot » et « lots par heure », 100 par heure par défaut | Oui |
| P13 | Adhérents sans e-mail | Messages dans l'espace membre seulement ; code PIN oublié via le gestionnaire ou l'administrateur | — |
| P14 | Informations à collecter (pièce d'identité, paroisse, photo) | Non collectées ; prévoir des champs facultatifs faciles à ajouter | — |
| P15 | Textes du site public (histoire, objectifs, bureau, contact) | Textes fictifs entre crochets, modifiables par l'administrateur | — |
| P16 | Code PIN de 6 chiffres pour la gestion ? | 4 chiffres minimum pour tous ; paramètre séparé pour la gestion, à 6 par défaut | Oui |
| P17 | Identifiant : le matricule est-il déjà utilisé sur les reçus et cartes ? | Matricule `MCSD-NNNN` généré par le site ; prévoir la saisie d'un matricule existant lors de la reprise des données | — |
| P18 | Demandes en ligne : où payer le frais ? suppression après un délai ? | Paiement au siège ou par mobile money au gestionnaire ; archivage automatique après 30 jours sans action | Oui (délai) |
| P19 | Vérification d'identité sans e-mail | Date de naissance et nom de l'ayant droit, ou présence en personne | — |
| P20 | Qui doit contribuer à un appel : seulement les adhérents actifs, ou aussi ceux en carence ? | Seulement les adhérents `actif` le jour du lancement | Oui |
| P21 | Section « Membres du bureau » retirée de la maquette | Ne pas l'afficher ; garder la table et l'écran d'administration en option ; retirer le lien « Le bureau » du menu public tant qu'elle est masquée | Oui (afficher ou non) |
| P22 | Reprise des données existantes (registres papier ou Excel) | Classeur Excel modèle (feuilles « Adhérents » et « Personnes ») téléchargé, rempli, puis déposé par le gestionnaire ou l'administrateur (16/12/2026) sur l'écran « Reprise des données » : tout le fichier est vérifié, rien n'est enregistré tant qu'il reste une erreur, l'import est confirmé après lecture du résumé (demande du porteur du projet, 15/12/2026). Import CSV en ligne de commande en secours. Frais initiaux considérés comme payés, carence à partir de la date d'adhésion (ou de déclaration), solde d'ouverture en dette ou en avance | — |
