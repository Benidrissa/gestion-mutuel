<?php

namespace App\Domain\Compte;

/**
 * R6 — Affectation des paiements.
 * - Un paiement règle d'abord les sommes dues les plus anciennes (par date limite, puis par date
 *   de création), puis l'appel en cours ; le surplus devient une avance.
 * - Une avance est automatiquement affectée à la prochaine somme due créée (« avance déduite »).
 *
 * Calcul rejoué dans l'ordre chronologique (date du mouvement, puis ordre de création), à partir
 * du registre : le résultat ne dépend que des mouvements, il peut toujours être recalculé.
 */
final class Affectation
{
    /**
     * @param  list<Mouvement>  $mouvements  mouvements valides (sans paiement annulé ni annulation)
     * @return list<array{credit: int, debit: int, montant: int, date: string}>
     */
    public static function calculer(array $mouvements): array
    {
        usort($mouvements, fn (Mouvement $a, Mouvement $b) => [$a->date, $a->id] <=> [$b->date, $b->id]);

        $dettes = [];   // sommes dues non soldées : id => [echeance, ordre, reste]
        $avances = [];  // crédits non utilisés, du plus ancien au plus récent : id => reste
        $affectations = [];

        foreach ($mouvements as $m) {
            if ($m->credit > 0) {
                $reste = $m->credit;
                uasort($dettes, fn ($a, $b) => [$a['echeance'], $a['ordre']] <=> [$b['echeance'], $b['ordre']]);
                foreach ($dettes as $id => $dette) {
                    if ($reste === 0) {
                        break;
                    }
                    $part = min($reste, $dette['reste']);
                    $affectations[] = ['credit' => $m->id, 'debit' => $id, 'montant' => $part, 'date' => $m->date];
                    $reste -= $part;
                    $dettes[$id]['reste'] -= $part;
                    if ($dettes[$id]['reste'] === 0) {
                        unset($dettes[$id]);
                    }
                }
                if ($reste > 0) {
                    $avances[$m->id] = $reste;
                }
            }

            if ($m->debit > 0) {
                $reste = $m->debit;
                foreach ($avances as $id => $dispo) {
                    if ($reste === 0) {
                        break;
                    }
                    $part = min($reste, $dispo);
                    $affectations[] = ['credit' => $id, 'debit' => $m->id, 'montant' => $part, 'date' => $m->date];
                    $reste -= $part;
                    $avances[$id] -= $part;
                    if ($avances[$id] === 0) {
                        unset($avances[$id]);
                    }
                }
                if ($reste > 0) {
                    $dettes[$m->id] = ['echeance' => $m->echeance ?? $m->date, 'ordre' => [$m->date, $m->id], 'reste' => $reste];
                }
            }
        }

        return $affectations;
    }
}
