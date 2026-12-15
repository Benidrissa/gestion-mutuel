# 2. Règles de gestion et cas de test

Chaque règle porte un numéro (R1, R2…) à reprendre dans le nom des tests. Les valeurs entre crochets sont des **paramètres** (voir R12) ; les valeurs indiquées sont celles d'aujourd'hui. Les règles marquées **[hypothèse Pn]** appliquent l'hypothèse du point ouvert n de `08-points-ouverts.md`.

## 2.1 Règles

### R1 — Positions
- Chaque personne déclarée, **adhérent principal compris**, est une position.
- Le nombre de positions d'un adhérent = nombre de ses personnes déclarées au statut « active ».
- Une personne décédée ou retirée ne compte plus pour les appels lancés après la date de son décès ou de son retrait. *Précision de mise en œuvre : elle ne compte pas non plus pour un appel lancé le jour même de son décès ou de son retrait.* **[hypothèse P3, P8]** : chaque membre de la famille nucléaire compte pour une position.

### R2 — Frais initial
- Adhérent principal : [frais par personne] = 5 000 F. **[hypothèse P2]** : il paie ses 5 000 F en plus du forfait famille.
- Famille nucléaire (conjoint(e) et enfants, au moins une personne) : [forfait famille] = 5 000 F pour l'ensemble.
- Toute autre personne rattachée : [frais par personne] = 5 000 F chacune.
- **[hypothèse P10]** Ajout après l'adhésion : une autre personne paie 5 000 F ; un conjoint ou un enfant ajouté à une famille nucléaire déjà payée ne paie rien ; un conjoint ou un enfant ajouté alors qu'aucune famille nucléaire n'était déclarée déclenche le forfait de 5 000 F.
- Le montant appliqué est celui du paramètre en vigueur à la **date de déclaration**.
- Le frais initial est une somme due (débit) inscrite au compte de l'adhérent à la création de l'adhésion ou de l'ajout.

### R3 — Carence et passage à « actif »
- La carence commence le jour où le frais initial est **entièrement payé**.
- Fin de carence = ce jour + [durée de carence] = 2 mois, en mois calendaires. Si le jour n'existe pas dans le mois d'arrivée, prendre le dernier jour du mois (31/12 + 2 mois = 28/02 ou 29/02).
- La durée appliquée est celle du paramètre en vigueur le jour du paiement complet.
- Statut de l'adhérent : `frais_initial_du` → `en_carence` → `actif`. Le passage à `actif` se fait automatiquement le jour de fin de carence (tâche quotidienne).
- **[hypothèse P10]** Une personne ajoutée plus tard a sa propre carence, calculée de la même façon à partir du paiement complet de son frais (ou de sa date de déclaration si elle ne paie rien). L'adhérent principal reste actif.

### R4 — Appel de contribution
- Un appel est lancé par un compte de gestion à la suite d'un décès enregistré.
- Montant par position : proposé à la valeur du paramètre en vigueur le jour du lancement, modifiable par le gestionnaire au moment du lancement (seul le gestionnaire lance un appel).
- Date limite = date de lancement + [délai de paiement] = 18 jours (02/12/2026 → 20/12/2026).
- **Adhérents concernés [hypothèse P20]** : les adhérents principaux au statut `actif` le jour du lancement. Ni ceux en carence, ni les suspendus, partis ou décédés.
- **[hypothèse P4]** L'adhérent endeuillé paie sa part comme les autres (paramètre « exempter l'adhérent endeuillé », valeur par défaut : non).
- Somme due par adhérent = positions le jour du lancement × montant par position. Elle est inscrite comme débit sur son compte, avec la date limite.
- **[hypothèse P9]** Un appel par décès.

### R5 — Solde
- Solde = total des paiements (crédits) − total des sommes dues (débits : frais initiaux et contributions).
- Solde négatif : reste à payer. Solde positif : avance.
- Le solde se calcule à partir du registre des mouvements ; il n'est jamais saisi à la main.

### R6 — Affectation des paiements
- Un paiement règle d'abord les sommes dues les plus anciennes (par date limite, puis par date de création), puis l'appel en cours ; le surplus devient une **avance**.
- Une avance est automatiquement affectée à la prochaine somme due créée (« avance déduite »).
- L'affectation est enregistrée (table des affectations) pour pouvoir afficher, pour chaque appel, ce qui est payé et ce qui reste.

### R7 — Arriérés et contribution en cours
- **Arriérés** = reste à payer des contributions dont la date limite est passée.
- **Contribution en cours** = reste à payer des contributions dont la date limite n'est pas encore passée.
- **Frais initial dû** = reste à payer du frais initial (affiché à part, pas compté dans les arriérés).
- **[hypothèse P6]** Aucune pénalité de retard. Le retard est seulement signalé (liste « en retard », message automatique).

### R8 — Éligibilité à l'appui en cas de décès
Pour un décès déclaré à une date D, l'appui est dû si toutes ces conditions sont remplies :
1. la personne décédée est une personne déclarée de l'adhérent, au statut « active » ;
2. l'adhérent principal est `actif` à la date D (ou était `actif` à la veille de son propre décès) ;
3. la carence de la personne décédée est terminée à la date D ;
4. l'adhérent n'a pas d'arriérés à la date D.

**[hypothèse P5]** Si une condition manque, l'écran l'affiche clairement et l'appui est mis « en attente de décision ». Seul le gestionnaire peut l'accorder quand même, avec un motif obligatoire inscrit au journal.

### R9 — Bénéficiaire et montant de l'appui
- Si la personne décédée est l'adhérent principal : l'ayant droit enregistré à la date du décès.
- Sinon : l'adhérent principal.
- Montant = [appui] en vigueur à la date du décès = 500 000 F.
- Le versement est enregistré avec sa date et son mode ; il apparaît dans les chiffres clés publics (cas assistés, montant décaissé).

### R10 — Changements de statut
- `decede` (adhérent principal) : plus aucun nouvel appel ; l'appui revient à l'ayant droit (R9).
- `parti` **[hypothèse P7]** : plus aucun nouvel appel ; les arriérés restent dus et visibles ; l'avance est signalée au gestionnaire pour remboursement manuel.
- `suspendu` : plus aucun nouvel appel et pas d'appui tant que dure la suspension.
- Chaque changement a une date d'effet, un motif, et passe au journal.

### R11 — Demandes d'adhésion en ligne
- Statuts : `nouvelle` → `a_completer` (aller-retour possible) → `validee` ou `refusee`.
- Référence : `DA-AAAA-NNNN` (numéro séquentiel par année).
- Au plus 3 demandes par numéro de téléphone et par jour.
- Contrôle des doublons : même numéro (actuel ou ancien) chez un adhérent ou une autre demande, ou même nom et date de naissance.
- La validation crée l'adhésion (R2, R3), attribue le matricule et ouvre l'accès en ligne.
- **[hypothèse P18]** Une demande `nouvelle` ou `a_completer` sans action depuis 30 jours est archivée automatiquement (paramètre).

### R12 — Paramètres
- Paramètres : frais par personne, forfait famille, durée de carence (mois), appui, montant par position, délai de paiement (jours), exemption de l'adhérent endeuillé, délai d'archivage des demandes, longueur minimale du code PIN, essais avant blocage, durée de blocage, durée du lien de réinitialisation, durée du code provisoire, limite de demandes par jour, fréquence de confirmation des numéros.
- Chaque valeur a une **date d'effet** ; la valeur applicable à une date est celle dont la date d'effet est la plus récente sans dépasser cette date.
- Une modification ne change jamais une somme déjà due.

### R13 — Matricule
- Format proposé : `MCSD-NNNN` (séquentiel, jamais réutilisé). Il ne change pas quand le téléphone ou l'e-mail change.

## 2.2 Cas chiffrés à reproduire en tests

Toutes les personnes ci-dessous sont fictives.

| Cas | Situation | Résultat attendu |
|---|---|---|
| A (R1, R2) | Adhérent principal + conjointe + 3 enfants + sa mère, déclarés le 10/01/2025 | 6 positions ; frais initial 5 000 + 5 000 + 5 000 = **15 000 F** |
| B (R3) | Cas A, frais initial entièrement payé le 15/01/2025 | Statut `en_carence` ; fin de carence **15/03/2025** ; `actif` le 15/03/2025 |
| C (R3) | Frais payé en entier le 31/12/2026 | Fin de carence **28/02/2027** |
| D (R3) | Frais de 15 000 F : 10 000 F payés le 05/01/2027, 5 000 F le 10/02/2027 | `frais_initial_du` jusqu'au 10/02/2027 ; fin de carence **10/04/2027** |
| E (R4) | Appel lancé le 02/12/2026, 1 000 F par position, adhérent du cas A | Dû **6 000 F** ; date limite **20/12/2026** |
| F (R4) | Adhérent en carence le jour du lancement | Aucune somme due pour cet appel |
| G (R5, R6) | Avance de 2 000 F, puis appel de 6 000 F | Avance déduite ; reste à payer **4 000 F** ; solde −4 000 F |
| H (R6, R7) | Ancien appel : 3 000 F impayés, date limite passée ; appel en cours : 6 000 F ; paiement de 5 000 F | 3 000 F sur l'ancien, 2 000 F sur l'appel en cours ; arriérés **0 F** ; contribution en cours **4 000 F** |
| I (R6) | Rien de dû ; paiement de 10 000 F ; puis appel de 6 000 F | Avance 10 000 F, puis **4 000 F** d'avance restante, solde +4 000 F |
| J (R12) | Montant par position 1 000 F (effet 01/01/2026), puis 1 500 F (effet 01/03/2027) | Appel du 15/02/2027 proposé à **1 000 F** ; appel du 05/03/2027 à **1 500 F** |
| K (R12) | Le frais par personne passe à 6 000 F le 01/06/2027 | Une personne déclarée le 31/05/2027 doit 5 000 F ; le 01/06/2027, 6 000 F ; aucune somme déjà due ne change |
| L (R8) | Mère ajoutée le 10/01/2027, frais payé le même jour ; décès le 01/02/2027 | Carence non terminée (fin le 10/03/2027) : **non éligible**, appui en attente de décision |
| M (R8) | Adhérent actif avec 3 000 F d'arriérés ; décès d'un enfant | **Non éligible** tant que les arriérés ne sont pas réglés ; décision du gestionnaire possible |
| N (R9) | Décès de l'adhérent principal actif, sans arriérés | Bénéficiaire : **l'ayant droit** ; appui **500 000 F** ; statut de l'adhérent `decede` |
| O (R1) | Décès d'un enfant le 05/12/2026 dans le cas A ; appel suivant le 10/01/2027 à 1 000 F | 5 positions ; dû **5 000 F** |
| P (R11) | 4e demande en ligne le même jour avec le même numéro | Refusée avec le message « Vous avez déjà envoyé 3 demandes aujourd'hui avec ce numéro. Le gestionnaire vous rappellera. » |
| Q (R11) | Demande en ligne avec un numéro qui figure dans l'historique d'un adhérent | Signalée comme doublon possible à l'examen |
