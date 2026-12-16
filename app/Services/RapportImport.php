<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Résultat de la vérification (ou de l'import) d'un fichier de reprise des données : erreurs
 * bloquantes, avertissements (doublons possibles) et résumé à comparer avec les registres.
 */
final class RapportImport
{
    /** @var list<array{feuille: ?string, ligne: ?int, message: string}> */
    public array $erreurs = [];

    /** @var list<array{feuille: ?string, ligne: ?int, message: string}> */
    public array $avertissements = [];

    public int $adherents = 0;

    public int $personnes = 0;

    /** @var array<string, int> statut (valeur de StatutAdherent) => nombre d'adhérents */
    public array $statuts = [];

    public int $sansMatricule = 0;

    public int $dettes = 0;

    public int $totalDettes = 0;

    public int $avances = 0;

    public int $totalAvances = 0;

    public bool $importe = false;

    public function erreur(?string $feuille, ?int $ligne, string $message): void
    {
        $this->erreurs[] = ['feuille' => $feuille, 'ligne' => $ligne, 'message' => $message];
    }

    public function avertissement(?string $feuille, ?int $ligne, string $message): void
    {
        $this->avertissements[] = ['feuille' => $feuille, 'ligne' => $ligne, 'message' => $message];
    }

    /** Aucune erreur et au moins une ligne à importer. */
    public function pret(): bool
    {
        return $this->erreurs === [] && $this->adherents + $this->personnes > 0;
    }

    /** « 12 adhérents et 30 personnes déclarées ». */
    public function resume(): string
    {
        $parties = [];
        if ($this->adherents > 0 || $this->personnes === 0) {
            $parties[] = pluriel($this->adherents, 'adhérent');
        }
        if ($this->personnes > 0) {
            $parties[] = pluriel($this->personnes, 'personne déclarée', 'personnes déclarées');
        }

        return implode(' et ', $parties);
    }

    /** « Adhérents, ligne 4 : téléphone manquant. » ; « Ligne 4 : … » pour un fichier CSV. */
    public static function texte(array $e): string
    {
        $ou = match (true) {
            $e['feuille'] !== null && $e['ligne'] !== null => "{$e['feuille']}, ligne {$e['ligne']}",
            $e['feuille'] !== null => "Feuille {$e['feuille']}",
            $e['ligne'] !== null => "Ligne {$e['ligne']}",
            default => null,
        };
        $message = rtrim($e['message'], '.').'.';

        return $ou !== null ? "{$ou} : {$message}" : Str::ucfirst($message);
    }
}
