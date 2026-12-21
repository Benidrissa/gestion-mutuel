<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Sauvegarde de la base en PHP pur (pas besoin de mysqldump sur l'hébergement) : un fichier
 * compressé de lignes JSON, une table après l'autre, dans un dossier NON public
 * (storage/app/private/sauvegardes). Restauration sur une base vide, après les migrations.
 *
 * Le fichier contient des données personnelles : à conserver en lieu sûr. Les codes PIN y sont
 * hachés ; les secrets de double vérification y sont chiffrés avec APP_KEY (à garder aussi).
 */
class SauvegardeService
{
    /** Tables métier, dans l'ordre de restauration. */
    public const TABLES = [
        'users', 'settings', 'site_contents', 'board_members', 'documents', 'key_figures', 'sequences', 'automatic_message_settings',
        'membership_requests', 'adherents', 'adherent_status_history', 'phones', 'persons', 'beneficiaries',
        'deaths', 'calls', 'payments', 'ledger_entries', 'allocations', 'call_lines',
        'messages', 'message_recipients', 'email_queue', 'recovery_codes', 'pin_reset_tokens', 'activation_tokens', 'audit_log',
    ];

    private function dossier(): string
    {
        return config('mcsd.sauvegardes.dossier');
    }

    /** @return string nom du fichier créé */
    public function sauvegarder(): string
    {
        $nom = 'mcsd-'.now()->format('Y-m-d-His').'.json.gz';
        Storage::disk('local')->makeDirectory($this->dossier());
        $chemin = Storage::disk('local')->path($this->dossier().'/'.$nom);
        $gz = gzopen($chemin, 'wb9');
        if (! $gz) {
            throw new RuntimeException("Impossible d'écrire la sauvegarde {$chemin}.");
        }
        gzwrite($gz, json_encode(['application' => 'mcsd', 'cree_le' => now()->toIso8601String(), 'tables' => self::TABLES])."\n");
        foreach (self::TABLES as $table) {
            DB::table($table)->orderBy(DB::raw('1'))->chunk(500, function ($lignes) use ($gz, $table) {
                gzwrite($gz, json_encode(['table' => $table, 'lignes' => $lignes->map(fn ($l) => (array) $l)->all()], JSON_UNESCAPED_UNICODE)."\n");
            });
        }
        gzclose($gz);

        return $nom;
    }

    /**
     * Restaure une sauvegarde sur une base vide (migrations déjà passées).
     *
     * @return array<string, int> nombre de lignes par table
     */
    public function restaurer(string $fichier, bool $forcer = false): array
    {
        $chemin = is_file($fichier) ? $fichier : Storage::disk('local')->path($this->dossier().'/'.basename($fichier));
        if (! is_file($chemin)) {
            throw new RuntimeException("Sauvegarde introuvable : {$fichier}");
        }
        if (! $forcer && (DB::table('adherents')->exists() || DB::table('users')->exists())) {
            throw new RuntimeException('La base n\'est pas vide : la restauration se fait sur une base vide (php artisan migrate:fresh), ou avec --force.');
        }

        $gz = gzopen($chemin, 'rb');
        $entete = json_decode((string) gzgets($gz), true);
        if (($entete['application'] ?? null) !== 'mcsd') {
            throw new RuntimeException('Ce fichier n\'est pas une sauvegarde MCSD.');
        }

        $comptes = [];
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($gz, $forcer, &$comptes) {
                // Les appareils mémorisés ne sont pas sauvegardés et ne survivent pas à une restauration :
                // chacun se reconnecte avec ses codes.
                DB::table('known_devices')->delete();
                if ($forcer) {
                    foreach (array_reverse(self::TABLES) as $table) {
                        DB::table($table)->delete();
                    }
                }
                while (($ligne = gzgets($gz)) !== false) {
                    $bloc = json_decode($ligne, true);
                    if (! isset($bloc['table']) || ! in_array($bloc['table'], self::TABLES, true)) {
                        continue;
                    }
                    foreach (array_chunk($bloc['lignes'], 200) as $lot) {
                        DB::table($bloc['table'])->insert($lot);
                    }
                    $comptes[$bloc['table']] = ($comptes[$bloc['table']] ?? 0) + count($bloc['lignes']);
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
            gzclose($gz);
        }

        return $comptes;
    }

    /** Supprime les sauvegardes plus anciennes que la durée de conservation. */
    public function purger(?int $jours = null): int
    {
        $jours ??= (int) config('mcsd.sauvegardes.conservation_jours');
        $n = 0;
        $limite = now()->subDays($jours);
        foreach ($this->liste() as $s) {
            if ($s['date']->lessThan($limite)) {
                Storage::disk('local')->delete($this->dossier().'/'.$s['nom']);
                $n++;
            }
        }

        return $n;
    }

    /** @return Collection<int, array{nom: string, taille: int, date: \Carbon\CarbonImmutable}> */
    public function liste(): Collection
    {
        return collect(Storage::disk('local')->files($this->dossier()))
            ->filter(fn ($f) => (bool) preg_match('/^mcsd-\d{4}-\d{2}-\d{2}-\d{6}\.json\.gz$/', basename($f)))
            ->map(fn ($f) => [
                'nom' => basename($f),
                'taille' => Storage::disk('local')->size($f),
                // La date vient du nom du fichier (écrit par l'application), pas de l'horloge du disque.
                'date' => \Carbon\CarbonImmutable::createFromFormat('Y-m-d-His', substr(basename($f), 5, 17)),
            ])->sortByDesc('nom')->values();
    }

    public function chemin(string $nom): ?string
    {
        $nom = basename($nom);
        $relatif = $this->dossier().'/'.$nom;

        return preg_match('/^mcsd-[\d-]+\.json\.gz$/', $nom) && Storage::disk('local')->exists($relatif) ? $relatif : null;
    }
}
