<?php

namespace App\Domain\Parametres;

/**
 * Catalogue des paramètres datés (R12). Les valeurs ci-dessous sont seulement les valeurs
 * INITIALES, inscrites une fois en base par la migration « insert_initial_data » ;
 * l'application lit toujours la base (Parametres::valeur), jamais ces constantes.
 */
enum Parametre: string
{
    // Règles de la mutuelle (montants en francs CFA entiers)
    case FraisParPersonne = 'frais_par_personne';
    case ForfaitFamille = 'forfait_famille';
    case AdherentInclusForfaitFamille = 'adherent_inclus_forfait_famille';      // P2
    case UnePositionParMembreFamille = 'une_position_par_membre_famille';     // P3
    case DureeCarenceMois = 'duree_carence_mois';
    case MontantAppui = 'montant_appui';
    case MontantParPosition = 'montant_par_position';
    case DelaiPaiementJours = 'delai_paiement_jours';
    case ExempterAdherentEndeuille = 'exempter_adherent_endeuille';           // P4
    case AppelInclutEnCarence = 'appel_inclut_en_carence';                     // P20
    case SuspensionApresAppelsImpayes = 'suspension_apres_appels_impayes';     // P6 (0 = désactivé)
    case DelaiArchivageDemandesJours = 'delai_archivage_demandes_jours';       // P18

    // Sécurité des accès
    case PinLongueurMin = 'pin_longueur_min';
    case PinLongueurMinGestion = 'pin_longueur_min_gestion';                   // P16
    case EssaisAvantBlocage = 'essais_avant_blocage';
    case DureeBlocageMinutes = 'duree_blocage_minutes';
    case BlocagesAvantAdmin = 'blocages_avant_admin';
    case DureeLienMinutes = 'duree_lien_minutes';
    case DureeCodeProvisoireHeures = 'duree_code_provisoire_heures';
    case DureeAppareilMemoriseJours = 'duree_appareil_memorise_jours';
    case DemandesMaxParJour = 'demandes_max_par_jour';
    case ConfirmationNumerosMois = 'confirmation_numeros_mois';

    // Communications (P12)
    case EmailsParLot = 'emails_par_lot';
    case LotsParHeure = 'lots_par_heure';

    // Site public (P21)
    case AfficherBureau = 'afficher_bureau';

    public function libelle(): string
    {
        return match ($this) {
            self::FraisParPersonne => 'Frais initial par personne',
            self::ForfaitFamille => 'Frais initial pour la famille nucléaire',
            self::AdherentInclusForfaitFamille => 'Adhérent principal inclus dans le forfait famille',
            self::UnePositionParMembreFamille => 'Chaque membre de la famille nucléaire compte pour une position',
            self::DureeCarenceMois => 'Période de carence',
            self::MontantAppui => 'Appui en cas de décès',
            self::MontantParPosition => 'Montant par position (par appel)',
            self::DelaiPaiementJours => 'Délai pour payer une contribution',
            self::ExempterAdherentEndeuille => "Exempter l'adhérent endeuillé de l'appel lancé pour son deuil",
            self::AppelInclutEnCarence => 'Les adhérents en carence contribuent aux appels',
            self::SuspensionApresAppelsImpayes => 'Suspension automatique après N appels impayés (0 = jamais)',
            self::DelaiArchivageDemandesJours => 'Archivage des demandes sans action',
            self::PinLongueurMin => 'Longueur minimale du code PIN (adhérents)',
            self::PinLongueurMinGestion => 'Longueur minimale du code PIN (comptes de gestion)',
            self::EssaisAvantBlocage => 'Essais avant blocage',
            self::DureeBlocageMinutes => 'Durée du blocage',
            self::BlocagesAvantAdmin => "Blocages avant déblocage par l'administrateur",
            self::DureeLienMinutes => 'Validité du lien « code PIN oublié »',
            self::DureeCodeProvisoireHeures => 'Validité du code PIN provisoire',
            self::DureeAppareilMemoriseJours => "Durée de mémorisation d'un appareil sans nouvelle visite",
            self::DemandesMaxParJour => 'Demandes en ligne au plus, par numéro et par jour',
            self::ConfirmationNumerosMois => 'Confirmation des numéros de téléphone',
            self::EmailsParLot => 'E-mails par lot',
            self::LotsParHeure => 'Lots par heure',
            self::AfficherBureau => 'Afficher les membres du bureau sur le site public',
        };
    }

    /** montant | mois | jours | minutes | heures | entier | booleen */
    public function type(): string
    {
        return match ($this) {
            self::FraisParPersonne, self::ForfaitFamille, self::MontantAppui, self::MontantParPosition => 'montant',
            self::DureeCarenceMois, self::ConfirmationNumerosMois => 'mois',
            self::DelaiPaiementJours, self::DelaiArchivageDemandesJours, self::DureeAppareilMemoriseJours => 'jours',
            self::DureeBlocageMinutes, self::DureeLienMinutes => 'minutes',
            self::DureeCodeProvisoireHeures => 'heures',
            self::AdherentInclusForfaitFamille, self::UnePositionParMembreFamille, self::ExempterAdherentEndeuille,
            self::AppelInclutEnCarence, self::AfficherBureau => 'booleen',
            default => 'entier',
        };
    }

    public function groupe(): string
    {
        return match ($this) {
            self::PinLongueurMin, self::PinLongueurMinGestion, self::EssaisAvantBlocage, self::DureeBlocageMinutes,
            self::BlocagesAvantAdmin, self::DureeLienMinutes, self::DureeCodeProvisoireHeures, self::DureeAppareilMemoriseJours,
            self::DemandesMaxParJour, self::ConfirmationNumerosMois => 'securite',
            self::EmailsParLot, self::LotsParHeure => 'communications',
            self::AfficherBureau => 'site',
            default => 'regles',
        };
    }

    public function valeurInitiale(): int|bool
    {
        return match ($this) {
            self::FraisParPersonne => 5000,
            self::ForfaitFamille => 5000,
            self::AdherentInclusForfaitFamille => false,
            self::UnePositionParMembreFamille => true,
            self::DureeCarenceMois => 2,
            self::MontantAppui => 500000,
            self::MontantParPosition => 1000,
            self::DelaiPaiementJours => 18,
            self::ExempterAdherentEndeuille => false,
            self::AppelInclutEnCarence => false,
            self::SuspensionApresAppelsImpayes => 0,
            self::DelaiArchivageDemandesJours => 30,
            self::PinLongueurMin => 4,
            self::PinLongueurMinGestion => 6,
            self::EssaisAvantBlocage => 5,
            self::DureeBlocageMinutes => 15,
            self::BlocagesAvantAdmin => 3,
            self::DureeLienMinutes => 30,
            self::DureeCodeProvisoireHeures => 48,
            self::DureeAppareilMemoriseJours => 90,
            self::DemandesMaxParJour => 3,
            self::ConfirmationNumerosMois => 12,
            self::EmailsParLot => 25,
            self::LotsParHeure => 4,
            self::AfficherBureau => false,
        };
    }

    /** Valeur lisible : « 5 000 F », « 2 mois », « Oui »… */
    public function formater(int|bool $valeur): string
    {
        return match ($this->type()) {
            'montant' => fcfa((int) $valeur),
            'mois' => $valeur.' mois',
            'jours' => $valeur.' jour'.($valeur > 1 ? 's' : ''),
            'minutes' => $valeur.' minute'.($valeur > 1 ? 's' : ''),
            'heures' => $valeur.' heure'.($valeur > 1 ? 's' : ''),
            'booleen' => $valeur ? 'Oui' : 'Non',
            default => (string) $valeur,
        };
    }

    /** Convertit la valeur stockée (texte) dans son type. */
    public function convertir(string $brut): int|bool
    {
        return $this->type() === 'booleen' ? $brut === '1' : (int) $brut;
    }

    public function stocker(int|bool $valeur): string
    {
        return $this->type() === 'booleen' ? ($valeur ? '1' : '0') : (string) (int) $valeur;
    }

    /** Paramètres modifiables avec une date d'effet sur l'écran Paramètres, par groupe. */
    public static function duGroupe(string $groupe): array
    {
        return array_values(array_filter(self::cases(), fn (self $p) => $p->groupe() === $groupe));
    }
}
