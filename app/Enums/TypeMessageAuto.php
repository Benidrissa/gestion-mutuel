<?php

namespace App\Enums;

enum TypeMessageAuto: string
{
    case LancementAppel = 'lancement_appel';
    case RappelAvantEcheance = 'rappel_avant_echeance';
    case Retard = 'retard';
    case PaiementRecu = 'paiement_recu';
    case FinCarence = 'fin_carence';
    case ChangementStatut = 'changement_statut';
    case CodePinModifie = 'code_pin_modifie';

    public function libelle(): string
    {
        return match ($this) {
            self::LancementAppel => "Lancement d'un appel de contribution",
            self::RappelAvantEcheance => 'Rappel avant la date limite',
            self::Retard => 'Retard après la date limite',
            self::PaiementRecu => 'Paiement reçu',
            self::FinCarence => 'Fin de la période de carence',
            self::ChangementStatut => 'Changement de statut',
            self::CodePinModifie => 'Code PIN modifié (sécurité, toujours envoyé)',
        };
    }

    /** Ces messages ne se désactivent pas : ils protègent le compte. */
    public function obligatoire(): bool
    {
        return $this === self::CodePinModifie;
    }
}
