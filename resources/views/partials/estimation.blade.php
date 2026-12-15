{{-- Estimation du frais initial. Calculée ici à partir de la saisie (le serveur refait le calcul à
     l'enregistrement) ; le JavaScript met l'aperçu à jour pendant la frappe. --}}
@php
    $nbFamille = old('famille_cochee', $familleCochee ?? false)
        ? count(array_filter(old('famille', $famille ?? []), fn ($p) => filled($p['name'] ?? null))) : 0;
    $nbAutres = count(array_filter(old('autres', $autres ?? []), fn ($p) => filled($p['name'] ?? null)));
    $lignes = \App\Domain\Adhesion\FraisInitial::adhesion($nbFamille, array_fill(0, $nbAutres, ''), $frais, $forfait, $inclus);
    $montantAdherent = $lignes[0]->montant;
@endphp
<div class="table-wrap" data-estimation data-frais-personne="{{ $frais }}" data-forfait="{{ $forfait }}" data-inclus="{{ $inclus ? '1' : '0' }}">
    <table class="t t--petite">
        <thead><tr><th scope="col">Élément</th><th scope="col" class="r">Montant</th></tr></thead>
        <tbody>
            <tr><td>Adhérent principal</td><td data-label="Montant" class="r" data-e-adherent>{{ fcfa($montantAdherent) }}</td></tr>
            <tr><td><span>Famille nucléaire (<span data-e-famille-nb>{{ $nbFamille }}</span> pers.)</span></td><td data-label="Montant" class="r" data-e-famille>{{ fcfa($nbFamille > 0 ? $forfait : 0) }}</td></tr>
            <tr><td><span>Autres personnes (<span data-e-autres-nb>{{ $nbAutres }}</span>)</span></td><td data-label="Montant" class="r" data-e-autres>{{ fcfa($nbAutres * $frais) }}</td></tr>
        </tbody>
        <tfoot><tr><td><span>Total (positions : <span data-e-positions>{{ \App\Domain\Adhesion\FraisInitial::positions($lignes) }}</span>)</span></td><td data-label="Total" class="r" data-e-total>{{ fcfa(\App\Domain\Adhesion\FraisInitial::total($lignes)) }}</td></tr></tfoot>
    </table>
</div>
