<?php

namespace App\Services;

use App\Domain\Parametres\Parametre;
use App\Domain\Parametres\Parametres;
use App\Enums\StatutAdherent;
use App\Enums\TypeMouvement;
use App\Models\Adherent;
use App\Models\Allocation;
use App\Models\LedgerEntry;
use App\Support\Journal;
use Carbon\CarbonImmutable;

/**
 * Tâche quotidienne (lancée par le planificateur) :
 * - passage à « actif » le jour de fin de carence (R3) ;
 * - rappels avant la date limite et messages de retard ;
 * - archivage des demandes sans action (P18) ;
 * - suspension après N appels impayés, si le paramètre est activé (P6, désactivé par défaut) ;
 * - suppression des fichiers de reprise des données déposés et jamais importés (plus d'un jour) ;
 * - oubli des appareils mémorisés restés sans visite plus longtemps que le délai (06-securite.md, 6.1).
 */
class TachesQuotidiennes
{
    public function __construct(
        private Parametres $parametres,
        private StatutService $statuts,
        private MessageService $messages,
        private DemandeService $demandes,
        private ImportService $import,
        private AppareilService $appareils,
    ) {}

    /** @return array<string, int> */
    public function executer(?CarbonImmutable $aujourdhui = null): array
    {
        $aujourdhui ??= CarbonImmutable::today();

        $actifs = 0;
        Adherent::where('status', StatutAdherent::EnCarence->value)->whereDate('waiting_ends_on', '<=', $aujourdhui->toDateString())
            ->get()->each(function (Adherent $a) use ($aujourdhui, &$actifs) {
                $this->statuts->appliquerStatutAutomatique($a, $aujourdhui);
                $actifs++;
            });

        return [
            'actifs' => $actifs,
            'messages' => $this->messages->rappelsEtRetards($aujourdhui),
            'demandes_archivees' => $this->demandes->archiverAnciennes($aujourdhui),
            'suspendus' => $this->suspendreSiImpayes($aujourdhui),
            'fichiers_reprise' => $this->import->purger(),
            'appareils_oublies' => $this->appareils->purger(),
        ];
    }

    private function suspendreSiImpayes(CarbonImmutable $aujourdhui): int
    {
        $n = $this->parametres->entier(Parametre::SuspensionApresAppelsImpayes, $aujourdhui);
        if ($n <= 0) {
            return 0;
        }
        $suspendus = 0;
        foreach (Adherent::where('status', StatutAdherent::Actif->value)->get() as $a) {
            $echues = LedgerEntry::where('adherent_id', $a->id)->where('type', TypeMouvement::Contribution->value)
                ->whereDate('due_on', '<', $aujourdhui->toDateString())->get();
            $impayees = $echues->filter(fn ($e) => (int) Allocation::where('debit_entry_id', $e->id)->sum('amount') < $e->debit)->count();
            if ($impayees >= $n) {
                Journal::avec('adherent.suspendu_auto', "{$impayees} appels impayés", fn () => $this->statuts->changer(
                    $a, StatutAdherent::Suspendu, $aujourdhui, "Suspension automatique : {$impayees} appels impayés", null));
                $suspendus++;
            }
        }

        return $suspendus;
    }
}
