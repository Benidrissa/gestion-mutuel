<?php

namespace App\Support;

use App\Models\Sequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Références séquentielles, jamais réutilisées :
 * matricule MCSD-NNNN (R13), demande DA-AAAA-NNNN (R11), appel AC-AAAA-NN, reçu R-AAAA-NNNNN.
 */
class References
{
    public static function matricule(): string
    {
        return sprintf('MCSD-%04d', self::suivant('matricule'));
    }

    public static function demande(CarbonInterface $date): string
    {
        return sprintf('DA-%d-%04d', $date->year, self::suivant('demande-'.$date->year));
    }

    public static function appel(CarbonInterface $date): string
    {
        return sprintf('AC-%d-%02d', $date->year, self::suivant('appel-'.$date->year));
    }

    public static function recu(CarbonInterface $date): string
    {
        return sprintf('R-%d-%05d', $date->year, self::suivant('recu-'.$date->year));
    }

    /**
     * Reprise des données (P17) : un matricule existant est saisi à la main ; le compteur passe
     * au-delà pour qu'il ne soit jamais attribué deux fois.
     */
    public static function reserverMatricule(string $matricule): void
    {
        if (preg_match('/^MCSD-(\d+)$/', $matricule, $m)) {
            DB::transaction(function () use ($m) {
                $ligne = self::ligne('matricule');
                if ($ligne->value < (int) $m[1]) {
                    $ligne->update(['value' => (int) $m[1]]);
                }
            });
        }
    }

    public static function suivant(string $nom): int
    {
        return DB::transaction(function () use ($nom) {
            $ligne = self::ligne($nom);
            $ligne->update(['value' => $ligne->value + 1]);

            return $ligne->value;
        });
    }

    private static function ligne(string $nom): Sequence
    {
        Sequence::query()->insertOrIgnore(['name' => $nom, 'value' => 0]);

        return Sequence::query()->lockForUpdate()->findOrFail($nom);
    }
}
