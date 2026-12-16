# 6. Sécurité et protection des données

## 6.1 Connexion

- Identifiant : **matricule** (ou l'e-mail s'il existe). Jamais le téléphone.
- Mot de passe : **code PIN** de [4] chiffres au moins (paramètre ; 6 recommandé pour la gestion, voir point ouvert 16).
- Codes refusés : `0000`, `1234`, `4321`, chiffres tous identiques, suites croissantes ou décroissantes, date de naissance (jjmm, mmaa, aaaa), ancien code.
- Stockage : hachage Argon2id (ou bcrypt), jamais en clair, jamais dans un journal.
- **Blocage** : après [5] essais erronés, accès bloqué [15] minutes ; après [3] blocages successifs, déblocage par le gestionnaire ou l'administrateur seulement. Le compteur est remis à zéro après une connexion réussie.
- Limite de débit supplémentaire par adresse IP sur la page de connexion et sur « code PIN oublié ».
- Messages d'erreur neutres : ne pas dire si le matricule existe.
- Session : cookie sécurisé (`Secure`, `HttpOnly`, `SameSite=Lax`), régénéré à la connexion ; déconnexion après 30 minutes d'inactivité pour la gestion, 7 jours avec « rester connecté » pour l'adhérent.

## 6.2 Double vérification (gestion)

- Obligatoire pour `admin`, `gestionnaire` et `consultation` : impossible d'utiliser l'espace de gestion sans l'avoir activée.
- TOTP à 6 chiffres (RFC 6238, 30 secondes, tolérance d'une période), application gratuite au choix de l'utilisateur.
- Activation : QR code généré sur le serveur, confirmation par un code, **8 codes de secours** affichés une seule fois et stockés hachés.
- Secret TOTP chiffré en base avec la clé de l'application.
- Réinitialisation par l'administrateur seulement, journalisée ; l'administrateur ne peut pas réinitialiser sa propre double vérification (prévoir une commande serveur de secours, documentée).

## 6.3 Code PIN oublié

- Avec e-mail : lien à usage unique valable [30] minutes, jeton stocké haché ; la page demande le nouveau code et sa confirmation. Réponse identique que le compte existe ou non.
- Sans e-mail : le gestionnaire ou l'administrateur vérifie l'identité (en personne, ou en rappelant un numéro de la fiche, avec la date de naissance et le nom de l'ayant droit) puis génère un **code provisoire** valable [48] heures, à changer à la première connexion.
- Chaque changement de code PIN déclenche un e-mail de confirmation (si une adresse existe) et une notification dans l'espace membre.
- Personne d'autre que l'adhérent ne choisit son code PIN. Le code provisoire est tiré au hasard, affiché une seule fois à celui qui le génère pour être remis en main propre, et doit être changé à la première connexion.

## 6.4 Droits

- Contrôle côté serveur pour chaque action (politiques Laravel par rôle), pas seulement dans l'interface.
- Un adhérent ne voit que ses propres données ; tester qu'il ne peut pas lire celles d'un autre en changeant un identifiant dans l'adresse.
- Le rôle `consultation` ne peut rien modifier.
- Opérations (demandes, adhésions, paiements et annulations, décès, décision d'appui hors règle, appels, messages) : gestionnaire seul ; l'administrateur n'y a pas accès. Fiche adhérent, code provisoire, déblocage d'un adhérent et reprise des données (import du classeur Excel, 16/12/2026) : gestionnaire et administrateur. Paramètres, comptes de gestion, journal, export, sauvegardes et documents à télécharger : administrateur principal seul (décision du porteur du projet, 15/12/2026 ; documents : 16/12/2026).
- Une annulation de paiement et une décision d'appui hors règle exigent un motif et sont inscrites au journal, que l'administrateur peut relire.

## 6.5 Formulaires publics

- Demande d'adhésion : jeton CSRF, champ piège invisible, question anti-robot simple (calcul ou question sur la mutuelle), au plus [3] demandes par numéro et par jour, limite par adresse IP.
- Aucune donnée d'un adhérent n'est affichée sur le site public.

## 6.6 Données personnelles

- Ne collecter que ce qui sert : identité, téléphone, e-mail facultatif, quartier, personnes déclarées, ayant droit.
- Numéros de téléphone en partie masqués dans l'espace adhérent (ex. `+225 07 •• •• 45 12`).
- Justificatifs de décès stockés hors du dossier public, servis seulement aux comptes de gestion.
- Documents à télécharger (statuts, règlement intérieur…) : stockés hors du dossier public sous un nom aléatoire, servis par l'application selon le choix de l'administrateur (tout le monde, adhérents connectés, personne) ; un document retiré ou réservé répond « introuvable » à qui n'y a pas droit. PDF, JPG ou PNG seulement (type vérifié sur le contenu du fichier), 16 Mo au plus (statuts scannés ; décision du porteur du projet, 16/12/2026), envoyés en téléchargement. L'écran rappelle de ne pas mettre de données personnelles dans un document public.
- Classeur de reprise des données : stocké hors du dossier public sous un nom aléatoire, supprimé après l'import ou l'abandon, et au plus tard le lendemain par la tâche quotidienne. Lu sans bibliothèque externe, sans entité XML externe (tout DTD est refusé), taille décompressée limitée ; 5 Mo et 2 000 lignes par feuille au plus.
- Journal de toutes les saisies et consultations sensibles (fiche complète, export).
- Exports réservés à l'administrateur et journalisés.
- Sauvegardes chiffrées ou stockées dans un espace non public.
- Prévoir une page « Données personnelles » sur le site public (texte à fournir par la mutuelle).

## 6.7 En-têtes et configuration

- HTTPS obligatoire, redirection de HTTP vers HTTPS, en-tête HSTS.
- En-têtes `Content-Security-Policy` (pas de script externe), `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`.
- `APP_DEBUG=false` en production ; erreurs consignées dans un fichier non public.
- Dépendances à jour ; `composer audit` sans alerte avant chaque mise en ligne.
