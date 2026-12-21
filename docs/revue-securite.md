# Revue de sécurité (lot 9)

Contrôle de `06-securite.md`, section par section, au 15/12/2026. « Test » renvoie au test automatique qui le vérifie.

| Exigence | Mise en œuvre | Vérifié par |
|---|---|---|
| **6.1 Connexion** | | |
| Identifiant : matricule ou e-mail, jamais le téléphone | `AccesService::trouver` (e-mail accepté seulement s'il est unique) | Test `Lot2…::test_connexion_par_matricule_ou_e_mail` |
| Code PIN ≥ [4] chiffres ; 6 pour la gestion (P16) | Paramètres `pin_longueur_min` et `pin_longueur_min_gestion` | `CodePinTest` |
| Codes refusés (0000, 1234, 4321, identiques, suites, date de naissance, ancien code) | `Domain\Securite\CodePin` | `CodePinTest`, `Lot2…::test_codes_interdits…` |
| Hachage Argon2id (bcrypt si absent), jamais en clair ni au journal | `config/hashing.php`, `Journal::CHAMPS_SECRETS` | `JournalTest`, `Lot2…::test_aucun_jeton…` |
| 5 essais → 15 min ; 3 blocages → gestionnaire ou administrateur ; remise à zéro après succès | `AccesService::verifierConnexion` (paramétrable) | `Lot2…::test_cinq_erreurs…` |
| Limite par adresse IP (connexion, code oublié) | Limiteurs `connexion`, `lien-pin` (larges : IP partagées des opérateurs mobiles) | — |
| Messages neutres | Même message que le matricule existe ou non ; blocage aussi pour un identifiant inconnu | `Lot2…::test_message_neutre…`, `test_un_identifiant_inconnu…` |
| Cookie `Secure`, `HttpOnly`, `SameSite=Lax`, régénéré à la connexion | `config/session.php`, `SESSION_SECURE_COOKIE=true` en production, `session()->regenerate()` | — |
| Session fermée après 30 min d'inactivité ; appareil mémorisé : codes demandés à la première connexion sur l'appareil seulement (21/12/2026) | `SESSION_LIFETIME=30` ; `AppareilService`, middleware `ReconnaitreAppareil`, table `known_devices` (jeton haché), oubli dans `User::booted`, paramètre `duree_appareil_memorise_jours` | `AppareilsMemorisesTest` |
| **6.2 Double vérification** | | |
| Obligatoire pour admin, gestionnaire, consultation | Middleware `totp` sur toutes les pages de gestion | `Lot2…::test_gestionnaire_sans_double_verification…` |
| TOTP 6 chiffres, 30 s, tolérance d'une période ; protection contre le rejeu | `pragmarx/google2fa`, `totp_last_step` | `Lot2…::test_code_totp…pas_de_rejeu`, `AppareilsMemorisesTest::test_gestion…` |
| QR code généré sur le serveur ; 8 codes de secours hachés, affichés une fois | `bacon/bacon-qr-code` (SVG), `AccesService::nouveauxCodesSecours` | `Lot2…::test_code_de_secours…` |
| Secret chiffré avec la clé de l'application | Cast `encrypted` sur `users.totp_secret` | `JournalTest` |
| Réinitialisation par l'administrateur seulement, pas la sienne ; commande de secours | `AccesService::reinitialiserTotp`, `mcsd:reset-2fa` | `Lot8…::test_reinitialiser_la_double_verification…` |
| **6.3 Code PIN oublié** | | |
| Lien unique, 30 min, haché, réponse identique | `pin_reset_tokens` (SHA-256), `demanderReinitialisation` | `Lot2…::test_code_pin_oublie…`, `test_lien_expire…` |
| Sans e-mail : code provisoire 48 h par le gestionnaire ou l'administrateur, à changer | `genererCodeProvisoire` (adhérent : gestionnaire ou admin ; compte de gestion : admin), middleware `pin.definitif` | `Lot2…::test_code_provisoire…`, `test_seul_l_administrateur…` |
| E-mail de confirmation et notification à chaque changement | Message automatique `code_pin_modifie` (non désactivable) | `Lot2…::test_activation_par_lien…` |
| Personne ne choisit le code PIN d'un autre | Code provisoire aléatoire, affiché une fois, changé à la première connexion | `Lot2…::test_code_provisoire…` |
| **6.4 Droits** | | |
| Contrôle côté serveur pour chaque action | Middlewares `role`, `can:operations.lire`, `can:operations.saisir`, `can:fiche.saisir`, `can:admin`, politiques `AdherentPolicy`, `PaymentPolicy` | Tests de droits des lots 3 à 8 |
| L'adhérent ne voit que ses données (même en changeant l'adresse) | Aucune adresse de l'espace adhérent ne contient d'identifiant, sauf le reçu (politique) | `Lot7…::test_un_adherent_ne_voit_pas…` |
| Consultation : lecture seule | Routes de saisie refusées (403), formulaires masqués | `Lot3…`, `Lot4…`, `Lot6…` |
| Répartition des rôles (décision du 15/12/2026) | Opérations au gestionnaire seul (l'administrateur n'y a pas accès) ; fiche et code provisoire aux deux ; paramètres, comptes, journal, export, sauvegardes, documents à l'administrateur | `Lot4…`, `Lot5…`, `Lot8…`, `Lot9…`, `DocumentsTest` |
| **6.5 Formulaires publics** | | |
| CSRF, champ piège, question anti-robot, 3 demandes par numéro et par jour, limite par IP | `DemandeAdhesionRequest`, `DemandeService`, limiteur `demandes` | `Lot1…`, cas P |
| Aucune donnée d'adhérent sur le site public | Seuls des totaux sont affichés | `Lot1…::test_accueil…` |
| **6.6 Données personnelles** | | |
| Collecte limitée ; numéros masqués dans l'espace adhérent | `tel_masque()` | `Lot7…::test_numeros_en_partie_masques` |
| Justificatifs hors du dossier public, servis à la gestion seulement | `storage/app/private/justificatifs`, route de gestion journalisée | `Lot5…::test_declaration…justificatif_prive` |
| Documents à télécharger servis selon leur visibilité | `storage/app/private/documents`, routes publique, adhérent et administrateur ; PDF, JPG, PNG, 16 Mo | `DocumentsTest` |
| Journal des saisies et consultations sensibles (fiche, export) | Trait `Journalise`, `adherent.consulte`, `export.adherents`, `sauvegarde.telechargee` | `JournalTest`, `Lot3…::test_export…` |
| Exports réservés à l'administrateur et journalisés | Politique `export` | `Lot3…` |
| Sauvegardes dans un espace non public | `storage/app/private/sauvegardes`, téléchargement administrateur journalisé | `Lot9…` |
| Page « Données personnelles » | `/donnees-personnelles` (texte à fournir par la mutuelle) | — |
| **6.7 En-têtes et configuration** | | |
| HTTPS obligatoire, redirection, HSTS | Middleware `ForcerHttps` (production), HSTS si HTTPS | — |
| CSP sans script extérieur, `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options` | Middleware `EntetesSecurite` (aucun script ni style en ligne) | `Lot1…::test_en_tetes_de_securite` |
| `APP_DEBUG=false` en production ; erreurs dans un fichier non public | `docs/deploiement.md`, étape 5 ; `storage/logs` | Liste de contrôle, annexe A |
| `composer audit` sans alerte | « No security vulnerability advisories found » le 15/12/2026 | — |

**Points restant à faire au moment de la mise en ligne** (hors du code) : HTTPS et redirection à vérifier sur l'hébergement réel, SPF et DKIM, copie de `APP_KEY` hors ligne, test de restauration sur le sous-domaine d'essai (voir `deploiement.md`, annexe A).
