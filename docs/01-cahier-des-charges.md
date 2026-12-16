# 1. Cahier des charges

*Version consolidée du 15 décembre 2026, à partir du cahier des charges initial et des décisions prises pendant la conception de la maquette. Le règlement intérieur de la mutuelle, annoncé, pourra préciser ou modifier certaines règles.*

## 1.1 Contexte

La **Mutuelle Chrétienne de Solidarité et de Développement (MCSD)** apporte un appui financier à ses adhérents principaux lorsqu'une personne qu'ils ont déclarée décède. Cet appui est financé par une contribution demandée à tous les autres adhérents principaux à chaque décès.

Le projet est un site internet adossé à une base de données qui :

- présente la mutuelle au public et reçoit les demandes d'adhésion ;
- tient le registre des adhérents principaux, des personnes déclarées et des ayants droit ;
- calcule les frais initiaux, les périodes de carence, les appels de contribution et le solde de chaque adhérent ;
- informe personnellement chaque adhérent de ce qu'il doit, de ses arriérés ou de son avance.

## 1.2 Fonctionnement de la mutuelle

1. **Adhérent principal** : il se déclare d'abord lui-même, puis déclare les personnes de son choix, qui lui sont rattachées. Chaque personne déclarée (lui compris) est une **position**.
2. **Frais initial** : 5 000 F par personne déclarée. Pour la **famille nucléaire** (conjoint ou conjointe et enfants), un forfait unique de 5 000 F pour l'ensemble. *(Montants paramétrables.)*
3. **Ayant droit** : sur la fiche d'adhésion, l'adhérent principal désigne une personne qui recevra l'appui si lui-même décède.
4. **Carence** : après paiement complet du frais initial, une période de carence (2 mois aujourd'hui, paramétrable) s'écoule avant que l'adhérent principal devienne **membre actif**.
5. **Appui** : 500 000 F (paramétrable) versés à l'adhérent principal actif qui enregistre le décès d'une personne qu'il a déclarée ; à son ayant droit si c'est lui qui décède.
6. **Appel de contribution** : à chaque décès, chaque adhérent principal doit payer **nombre de positions déclarées × montant par position**, montant fixé par l'administrateur principal (paramètre), que le gestionnaire peut ajuster au lancement de l'appel.
7. **Délai de paiement** : 18 jours (paramétrable) après le lancement de l'appel.
8. **Communication personnelle** : chaque adhérent est informé de la contribution attendue, de ses arriérés ou de son avance, avec les montants.
9. **Solde** : une fois un paiement enregistré, l'adhérent voit le résultat sur son solde.

## 1.3 Rôles

| Rôle | Accès | Peut modifier |
|---|---|---|
| Visiteur public | Site public, demande d'adhésion en ligne | Rien (il envoie seulement une demande) |
| Adhérent principal | Son espace : personnes déclarées, cotisations, solde, notifications, compte | Son propre code PIN uniquement |
| Gestionnaire | Espace de gestion : tableau de bord, demandes, adhésions, paiements, décès et appels, communications, fiches des adhérents | **Seul** : examen et validation des demandes, nouvelles adhésions, paiements, reçus et annulations, déclaration des décès, appui hors règle et versement, lancement des appels (montant par position modifiable au lancement), messages. **Avec l'administrateur** : fiche adhérent (téléphones, personnes, statut, ayant droit), code PIN provisoire et déblocage d'un adhérent, reprise des données (import du classeur Excel) |
| Administrateur principal | Liste et fiches des adhérents, reprise des données, paramètres, comptes de gestion, journal, export, sauvegardes, contenu du site public ; **aucun accès** au tableau de bord, aux demandes, aux adhésions, aux paiements, aux décès et appels ni aux communications | Fiche adhérent, code PIN provisoire et déblocage d'un adhérent, reprise des données (avec le gestionnaire) ; seul : paramètres, comptes de gestion (codes PIN et double vérification de ces comptes), contenu du site public |
| Consultation (proposé) | Espace de gestion en lecture | Rien (trésorier, commissaire aux comptes) — à confirmer |

*Répartition décidée par le porteur du projet le 15/12/2026 : les opérations relèvent du gestionnaire seul ; la fiche adhérent et le code provisoire relèvent du gestionnaire et de l'administrateur. Le 16/12/2026, la reprise des données (import des adhérents, de leurs personnes et de leur solde d'ouverture) est ouverte aussi à l'administrateur.*

## 1.4 Périmètre fonctionnel

### Site public
- Présentation, « comment fonctionne la mutuelle » avec les valeurs des paramètres en vigueur.
- **Chiffres clés calculés automatiquement** : nombre total de personnes déclarées, d'adhérents principaux, de cas de deuil assistés, montant total décaissé. Pour chaque chiffre, l'administrateur peut afficher à la place une valeur qu'il saisit (par exemple pour compter les années d'avant le site), puis revenir au calcul (demande du porteur du projet, 16/12/2026).
- Historique, objectifs, membres du bureau, contact (textes saisis par l'administrateur).
- **Documents à télécharger** (statuts, règlement intérieur, procès-verbaux…) déposés par l'administrateur, qui choisit pour chacun s'il est public ou réservé aux adhérents (demande du porteur du projet, 16/12/2026).
- **Demande d'adhésion en ligne** sans compte : téléphone obligatoire, e-mail facultatif, personnes déclarées, ayant droit, question anti-robot simple.

### Espace adhérent (lecture seule)
- Tableau de bord : contribution attendue, date limite, solde, arriérés, avance.
- Personnes déclarées et ayant droit.
- Appels de contribution et relevé de compte.
- Notifications personnelles.
- Mon compte : informations en lecture, changement du code PIN.
- Documents de la mutuelle : ceux du site public et ceux réservés aux adhérents.

### Espace de gestion
- Tableau de bord et liste « À traiter ».
- Demandes en ligne : examen, contrôle des doublons, validation, demande de complément, refus.
- Adhérents : recherche (y compris par ancien numéro), filtres, fiche complète, statuts (actif, décédé, parti, suspendu), téléphones et historique, ayant droit, accès en ligne.
- Nouvelle adhésion (fiche en 6 sections).
- Décès et appels de contribution.
- Paiements et reçus.
- Communications (messages personnalisés, messages automatiques, envoi des e-mails par lots).
- Paramètres, comptes de gestion, sécurité, contenu du site, documents à télécharger (administrateur principal).

## 1.5 Contraintes

- **Coût** : aucun service payant en dehors de l'hébergement. Pas de SMS. E-mails par la messagerie de l'hébergement.
- **Sécurité** : code PIN d'au moins 4 chiffres avec blocage après erreurs, double vérification TOTP pour les comptes de gestion, journal de toutes les saisies.
- **Téléphones** : obligatoire pour l'adhérent principal, souvent changé ; matricule comme identifiant ; historique des numéros ; second numéro facultatif.
- **Accès mobile d'abord** : la plupart des utilisateurs viendront d'un téléphone.
- **Langue** : français.

## 1.6 Hors périmètre (pour la première version)

- Paiement en ligne (mobile money) : les paiements sont enregistrés par le gestionnaire (voir point ouvert 11).
- Application mobile native : le site est pensé pour le navigateur du téléphone.
- Envoi de SMS.

## 1.7 Texte d'origine

Le besoin exprimé au départ par le porteur du projet, conservé tel quel, est en annexe : `docs/annexe-besoin-initial.md`.
