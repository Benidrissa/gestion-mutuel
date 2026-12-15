{{-- Autres personnes rattachées (hors famille nucléaire). --}}
@php $valeurs = $valeurs ?? []; $n = max(5, count($valeurs) + 2); @endphp
<div class="col" data-lignes="{{ count($valeurs) }}">
    @for ($i = 0; $i < $n; $i++)
        <div class="bloc-personne" data-ligne data-ligne-autre>
            <div class="bloc-personne-head">Autre personne {{ $i + 1 }} <span class="muted small">{{ fcfa($frais) }} · 1 position</span></div>
            <div class="fields fields--2">
                <x-champ name="autres[{{ $i }}][name]" label="Nom et prénom" :value="$valeurs[$i]['name'] ?? null" data-nom autocomplete="off" />
                <x-champ name="autres[{{ $i }}][relation_detail]" label="Lien avec l'adhérent" placeholder="ex. mère, frère" :value="$valeurs[$i]['relation_detail'] ?? null" />
                <x-champ name="autres[{{ $i }}][birth_date]" type="date" label="Date de naissance" :value="$valeurs[$i]['birth_date'] ?? null" />
            </div>
        </div>
    @endfor
    <div><button type="button" class="btn btn--secondaire" data-ajouter hidden>+ Ajouter une autre personne</button></div>
</div>
