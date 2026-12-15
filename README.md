# Dossier de développement du site de la mutuelle MCSD

Ce dossier contient tout ce qu'il faut pour confier le développement du site à un agent IA de programmation (par exemple Claude Code) ou à un développeur.

## Contenu

| Fichier | Rôle |
|---|---|
| `AGENTS.md` | Consignes pour l'agent : contraintes, façon de travailler, ce qu'il ne doit pas faire |
| `CLAUDE.md` | Renvoie vers `AGENTS.md` (lu automatiquement par Claude Code) |
| `prompt-de-demarrage.md` | Le premier message à envoyer à l'agent |
| `docs/01-cahier-des-charges.md` | Besoin, rôles, périmètre |
| `docs/02-regles-de-gestion.md` | Règles de calcul et 17 cas chiffrés à tester |
| `docs/03-ecrans.md` | Description des 19 écrans (version 4, mobile d'abord) |
| `docs/04-modele-de-donnees.md` | Tables de la base de données |
| `docs/05-architecture-technique.md` | PHP, MySQL, hébergement mutualisé, déploiement |
| `docs/06-securite.md` | Code PIN, double vérification, droits, données personnelles |
| `docs/07-plan-de-developpement.md` | 10 lots dans l'ordre, avec critères d'acceptation |
| `docs/08-points-ouverts.md` | 22 questions à trancher et l'hypothèse appliquée en attendant |
| `docs/annexe-besoin-initial.md` | Le texte du besoin d'origine |
| `maquette/` | Code HTML des 19 écrans et repères visuels |

## Comment l'utiliser

1. **Relire `docs/08-points-ouverts.md`** avec le bureau. Chaque réponse obtenue avant le démarrage évite une reprise plus tard. Corriger la colonne « Hypothèse » quand une décision est prise.
2. **Vérifier l'offre d'hébergement** : version de PHP, base MySQL ou MariaDB, accès SSH, tâches planifiées (cron), nombre d'e-mails autorisés par heure. Noter les réponses en tête de `docs/05-architecture-technique.md`.
3. **Créer un dépôt** (par exemple sur GitHub, en privé) et y copier ce dossier tel quel, à la racine.
4. **Ouvrir l'agent** dans ce dépôt et lui envoyer le contenu de `prompt-de-demarrage.md`.
5. **Suivre lot par lot** : à la fin de chaque lot, l'agent fait un compte rendu ; tester sur un téléphone, puis lui dire de passer au lot suivant.
6. **Garder la main sur la mise en ligne** : l'agent ne touche ni à l'hébergement réel ni à de vraies données sans votre accord écrit.

## À savoir

- Toutes les données de la maquette et des tests sont fictives.
- Le règlement intérieur, quand il sera disponible, pourra changer des règles : l'ajouter dans `docs/` et demander à l'agent de mettre à jour les règles et les tests.
- Ce dossier décrit une proposition technique (PHP et Laravel sur hébergement mutualisé) ; elle reste à confirmer avec l'hébergement choisi.
