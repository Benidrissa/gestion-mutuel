# 4. Modèle de données proposé

Schéma de départ pour MySQL 8 ou MariaDB 10.6 et plus (`utf8mb4`). L'agent peut l'ajuster, à condition de garder les principes ci-dessous et de documenter chaque écart.

## 4.1 Principes

- **Montants** en `INT UNSIGNED` (francs CFA entiers). Jamais de `FLOAT` ni de `DECIMAL` à virgule.
- **Registre des mouvements** : le solde n'est jamais stocké comme une valeur saisie ; il se calcule à partir des mouvements (un cache est permis s'il est recalculé par le même code).
- **Historique plutôt qu'écrasement** pour les téléphones, l'ayant droit, les statuts et les paramètres.
- **Pas de suppression physique** des données métier : annulation ou archivage avec date, motif et auteur.
- Chaque table métier a `created_at`, `updated_at`, et `created_by` / `updated_by` (identifiant du compte) quand une personne saisit.
- Dates en `DATE`, horodatages en `DATETIME` stockés en UTC (affichage en `Africa/Abidjan`, qui est aussi UTC+0).

## 4.2 Tables

### Comptes et sécurité

**users** — comptes de connexion
| Colonne | Type | Remarque |
|---|---|---|
| id | PK | |
| role | ENUM('admin','gestionnaire','consultation','adherent') | |
| adherent_id | FK nullable | renseigné pour le rôle adherent |
| login | VARCHAR unique | matricule pour un adhérent ; identifiant choisi pour la gestion |
| email | VARCHAR nullable | copie de l'e-mail de l'adhérent ou e-mail du compte de gestion |
| pin_hash | VARCHAR | Argon2id (ou bcrypt si Argon2 indisponible) |
| pin_temporary | BOOL | code provisoire à changer à la prochaine connexion |
| pin_expires_at | DATETIME nullable | fin de validité du code provisoire |
| totp_secret | TEXT nullable | chiffré avec la clé de l'application |
| totp_enabled_at | DATETIME nullable | |
| failed_attempts | TINYINT | remis à 0 après succès |
| locked_until | DATETIME nullable | blocage temporaire |
| lock_count | TINYINT | nombre de blocages successifs |
| blocked_by_admin | BOOL | après 3 blocages |
| last_login_at | DATETIME nullable | |
| is_active | BOOL | |

**recovery_codes** — codes de secours TOTP : `id, user_id, code_hash, used_at`.

**pin_reset_tokens** — liens « code PIN oublié » : `id, user_id, token_hash, expires_at, used_at, requested_ip_hash`.

**activation_tokens** — liens d'activation (choix du premier code PIN) : mêmes colonnes.

**audit_log** — journal
| Colonne | Type | Remarque |
|---|---|---|
| id | PK | |
| user_id | FK nullable | null pour une action du système (tâche planifiée) |
| action | VARCHAR | ex. `adherent.status_changed`, `payment.cancelled` |
| subject_type / subject_id | VARCHAR / BIGINT | objet concerné |
| before / after | JSON nullable | sans aucun code PIN ni secret |
| reason | VARCHAR nullable | motif quand il est demandé |
| ip_hash | VARCHAR nullable | |
| created_at | DATETIME | |

### Paramètres et contenu

**settings** — `id, key, value (VARCHAR), effective_from (DATE), created_by, created_at`. Plusieurs lignes par clé ; la valeur applicable est la dernière dont `effective_from` ≤ date de référence. Clés : voir R12.

**site_contents** — `key` (histoire, objectifs, contact…), `title`, `body`, `updated_by`, `updated_at`.

**key_figures** — `id, key (personnes | adherents | cas_assistes | montant_decaisse), manual_value nullable, updated_by, created_at, updated_at`. Valeur saisie par l'administrateur pour un chiffre clé du site public ; `manual_value` vide (ou ligne absente) = calcul automatique (ajout du 16/12/2026).

**board_members** — `id, name, role_title, photo_path, position, is_visible` (section bureau, actuellement retirée de la maquette, à garder en option).

**documents** — `id, title, description, visibility (public | adherents | retire), file_path, file_extension, file_size, original_name, position, created_by, updated_by, created_at, updated_at`. Documents à télécharger déposés par l'administrateur (ajout du 16/12/2026). Le fichier est rangé dans `storage/app/private/documents` sous un nom aléatoire et servi par l'application selon `visibility` ; un document ne se supprime pas, il se retire.

### Demandes et adhérents

**membership_requests** — demandes en ligne
| Colonne | Type | Remarque |
|---|---|---|
| id | PK | |
| reference | VARCHAR unique | `DA-AAAA-NNNN` |
| status | ENUM('nouvelle','a_completer','validee','refusee','archivee') | |
| phone | VARCHAR | normalisé, pour la limite par jour et les doublons |
| data | JSON | tout le formulaire (adhérent, personnes, ayant droit) |
| missing_note | TEXT nullable | ce qui manque (à compléter) |
| refusal_reason | ENUM nullable | doublon, invérifiable, non sérieuse, autre |
| internal_comment | TEXT nullable | |
| checks | JSON | cases cochées à l'examen (numéro appelé, identité, frais reçu…) |
| handled_by / handled_at | FK / DATETIME nullable | |
| adherent_id | FK nullable | après validation |
| ip_hash | VARCHAR | |
| created_at | DATETIME | |

**adherents** — adhérents principaux
| Colonne | Type | Remarque |
|---|---|---|
| id | PK | |
| matricule | VARCHAR unique | `MCSD-NNNN`, jamais réutilisé |
| last_name, first_names | VARCHAR | |
| birth_date | DATE | |
| sex | ENUM('F','M') | |
| neighbourhood | VARCHAR | quartier ou adresse |
| email | VARCHAR nullable | |
| joined_on | DATE | date d'adhésion |
| status | ENUM('frais_initial_du','en_carence','actif','suspendu','decede','parti') | |
| waiting_ends_on | DATE nullable | fin de carence |
| request_id | FK nullable | demande d'origine |

**adherent_status_history** — `id, adherent_id, old_status, new_status, effective_on, reason, created_by, created_at`.

**phones** — téléphones avec historique
| Colonne | Type | Remarque |
|---|---|---|
| id | PK | |
| adherent_id | FK | |
| number | VARCHAR | format international normalisé (ex. +225…) |
| kind | ENUM('principal','second') | |
| is_current | BOOL | un seul numéro courant par type |
| confirmed_on | DATE nullable | dernière confirmation |
| replaced_on | DATE nullable | |
| created_by, created_at | | |

Index sur `number` pour retrouver un adhérent par un ancien numéro.

**persons** — personnes déclarées (positions)
| Colonne | Type | Remarque |
|---|---|---|
| id | PK | |
| adherent_id | FK | |
| relation | ENUM('principal','conjoint','enfant','autre') | une seule ligne `principal` par adhérent |
| relation_detail | VARCHAR nullable | ex. mère, frère |
| is_nuclear_family | BOOL | conjoint ou enfant |
| last_name, first_names | VARCHAR | |
| birth_date | DATE nullable | |
| sex | ENUM nullable | |
| declared_on | DATE | |
| initial_fee_paid_on | DATE nullable | date du paiement complet de son frais |
| waiting_ends_on | DATE nullable | sa fin de carence |
| status | ENUM('active','decedee','retiree') | |
| status_on | DATE nullable | date du décès ou du retrait |

**beneficiaries** — ayants droit avec historique : `id, adherent_id, name, relation, phone, valid_from, valid_to, created_by`.

### Argent

**ledger_entries** — registre des mouvements
| Colonne | Type | Remarque |
|---|---|---|
| id | PK | |
| adherent_id | FK | |
| entry_date | DATE | |
| type | ENUM('frais_initial','contribution','paiement','annulation_paiement','ajustement') | |
| label | VARCHAR | libellé affiché au relevé |
| debit | INT UNSIGNED | somme due |
| credit | INT UNSIGNED | somme payée |
| due_on | DATE nullable | date limite pour une contribution |
| call_id | FK nullable | |
| payment_id | FK nullable | |
| person_id | FK nullable | pour un frais initial |
| created_by | FK nullable | |

**payments** — `id, adherent_id, amount, purpose ENUM('contribution','arrieres','frais_initial','avance'), method ENUM('especes','mobile_money','virement'), paid_on, receipt_number (unique), note, created_by, cancelled_at, cancelled_by, cancel_reason`.

**allocations** — affectation d'un crédit à une somme due : `id, credit_entry_id, debit_entry_id, amount, created_at`.

### Décès et appels

**deaths** — `id, person_id, adherent_id, died_on, document_path nullable, eligibility JSON (résultat de chaque condition R8), decision ENUM('eligible','en_attente','accorde_par_admin','refuse'), decision_reason, beneficiary_type ENUM('adherent','ayant_droit'), beneficiary_name, support_amount, paid_on nullable, payment_method nullable, created_by`.

**calls** — appels de contribution : `id, reference (unique, ex. AP-2026-07), death_id, amount_per_position, launched_on, due_on, positions_total, expected_total, status ENUM('en_cours','clos'), created_by`.

**call_lines** — `id, call_id, adherent_id, positions, amount_due, ledger_entry_id`.

### Messages

**messages** — `id, subject, body_template, audience ENUM('un_adherent','actifs','en_retard','appel_non_paye','en_carence'), channel ENUM('espace','espace_email'), automatic_type nullable, created_by, created_at`.

**message_recipients** — `id, message_id, adherent_id, rendered_subject, rendered_body, read_at nullable, email_status ENUM('sans_email','a_envoyer','envoye','echec'), emailed_at nullable`.

**email_queue** — file d'envoi par lots : `id, to_address, subject, body, status ENUM('a_envoyer','envoye','echec'), attempts, last_error, available_at, sent_at`. (Avec Laravel, la table `jobs` de la file `database` peut remplir ce rôle.)

**automatic_message_settings** — `type` (lancement_appel, rappel_avant_echeance, retard, paiement_recu, fin_carence, changement_statut), `is_enabled`, `template`, `days_before` nullable.

## 4.3 Calculs dérivés (pas de colonnes saisies)

- Positions actives d'un adhérent : `COUNT(persons WHERE status='active')`.
- Solde : `SUM(credit) − SUM(debit)` sur `ledger_entries`.
- Reste à payer d'une somme due : `debit − SUM(allocations.amount)`.
- Chiffres clés publics : adhérents principaux non partis ni décédés, personnes actives, décès avec appui versé, somme des appuis versés. Une valeur saisie dans `key_figures` remplace le calcul pour ce chiffre.

## 4.4 Écarts de mise en œuvre (lot 0 à 9)

Le schéma réel est dans `database/migrations`. Écarts par rapport à la proposition ci-dessus, tous sans effet sur les règles :

| Table | Écart | Pourquoi |
|---|---|---|
| `audit_log` | `before` / `after` s'appellent `old_values` / `new_values` ; `subject_id` est un texte | `BEFORE` est un mot réservé de MySQL ; certaines clés ne sont pas des nombres |
| `users` | + `name`, `pin_changed_at`, `totp_last_step`, `activated_at`, `provisional_requested_at`, `remember_token`, `created_by`/`updated_by` | Affichage, protection contre le rejeu du code TOTP, suivi de l'activation (`remember_token` ne sert plus depuis les appareils mémorisés) |
| `known_devices` | Table ajoutée (21/12/2026) : `id, user_id, token_hash, last_used_at` | Appareils mémorisés (`06-securite.md`, 6.1) : empreinte SHA-256 du jeton du cookie, date de la dernière visite ; ligne supprimée quand l'appareil est oublié |
| `persons` | + `at_adhesion`, `fee_entry_id` | Distinguer les personnes de l'adhésion (carence commune) de celles ajoutées plus tard (carence propre, P10) ; relier chaque personne à la somme due qui couvre son frais (le forfait famille couvre plusieurs personnes) |
| `adherents` | + `status_since`, `initial_fee_paid_on`, `created_by`/`updated_by` | Affichage du statut et de la date de paiement complet |
| `phones` | + `owner_label` | Second numéro « celui d'un proche » : à qui il appartient |
| `payments` | + `call_id`, `external_reference` | Appel concerné ; référence de la transaction mobile money |
| `allocations` | + `allocated_on` | Situation du compte à une date passée (éligibilité R8 : arriérés à la date du décès) |
| `deaths` | + `decided_by`, `decided_at`, `person_id` unique | Traçabilité de la décision ; une personne ne décède qu'une fois |
| `calls` | Référence `AC-AAAA-NN` (comme la maquette) ; + `closed_at`, `closed_by` ; `death_id` unique | Un appel par décès (P9), protection contre le double clic |
| `messages` | + `target_adherent_id`, `call_id`, `status`, `scheduled_at`, `sent_at` | Messages « un adhérent », champs d'un appel, messages programmés |
| `email_queue` | + `priority`, `message_recipient_id` | Les liens de code PIN passent avant les messages groupés ; suivi par destinataire |
| `membership_requests` | + `missing_notified_by` | Demandeur prévenu par téléphone ou par e-mail |
| nouvelle : `sequences` | Compteurs des matricules et références | Jamais réutilisés, y compris après une reprise de matricules existants (P17) |

Les enregistrements des tables `settings`, `automatic_message_settings` et `site_contents` sont créés par une migration (`insert_initial_data`) : une base neuve est utilisable sans données fictives.

