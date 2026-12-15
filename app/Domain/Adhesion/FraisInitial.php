<?php

namespace App\Domain\Adhesion;

use App\Enums\Relation;

/**
 * R2 — Frais initial.
 * - Adhérent principal : [frais par personne] (P2 : en plus du forfait famille, sauf paramètre contraire).
 * - Famille nucléaire (conjoint(e) et enfants, au moins une personne) : [forfait famille] pour l'ensemble.
 * - Toute autre personne : [frais par personne] chacune.
 * Les montants sont ceux en vigueur à la date de déclaration (lus par l'appelant).
 */
final class FraisInitial
{
    /**
     * @param  list<string>  $autres  noms des autres personnes (pour le libellé)
     * @return list<LigneFrais>
     */
    public static function adhesion(int $nbFamille, array $autres, int $fraisParPersonne, int $forfaitFamille, bool $adherentInclusForfait = false): array
    {
        $lignes = [];
        $adherentDansForfait = $adherentInclusForfait && $nbFamille > 0;

        $lignes[] = new LigneFrais(LigneFrais::ADHERENT, 'Adhérent principal', $adherentDansForfait ? 0 : $fraisParPersonne, 1);

        if ($nbFamille > 0) {
            $lignes[] = new LigneFrais(
                LigneFrais::FORFAIT,
                'Famille nucléaire ('.self::personnes($nbFamille).')'.($adherentDansForfait ? ', adhérent compris' : ''),
                $forfaitFamille,
                $nbFamille,
            );
        }

        foreach (array_values($autres) as $i => $nom) {
            $lignes[] = new LigneFrais(LigneFrais::PERSONNE, $nom, $fraisParPersonne, 1, $i);
        }

        return $lignes;
    }

    /** @param list<LigneFrais> $lignes */
    public static function total(array $lignes): int
    {
        return array_sum(array_map(fn (LigneFrais $l) => $l->montant, $lignes));
    }

    /** @param list<LigneFrais> $lignes */
    public static function positions(array $lignes): int
    {
        return array_sum(array_map(fn (LigneFrais $l) => $l->positions, $lignes));
    }

    /**
     * P10 — ajout d'une personne après l'adhésion :
     * - une autre personne paie [frais par personne] ;
     * - un conjoint ou un enfant ajouté à une famille nucléaire déjà déclarée ne paie rien ;
     * - un conjoint ou un enfant ajouté sans famille nucléaire déclarée déclenche le forfait.
     */
    public static function ajout(Relation $relation, bool $familleDejaDeclaree, int $fraisParPersonne, int $forfaitFamille): int
    {
        if ($relation->estFamilleNucleaire()) {
            return $familleDejaDeclaree ? 0 : $forfaitFamille;
        }

        return $fraisParPersonne;
    }

    private static function personnes(int $n): string
    {
        return $n.' personne'.($n > 1 ? 's' : '');
    }
}
