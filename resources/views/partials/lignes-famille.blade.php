{{-- Lignes de la famille nucléaire (conjoint(e) et enfants). $valeurs : lignes déjà saisies. --}}
@php $valeurs = $valeurs ?? []; $n = max(8, count($valeurs) + 2); @endphp
<div class="col" data-lignes="{{ max(2, count($valeurs)) }}">
    @for ($i = 0; $i < $n; $i++)
        <div class="bloc-personne" data-ligne data-ligne-famille>
            <div class="bloc-personne-head">Personne {{ $i + 1 }} de la famille</div>
            <div class="fields fields--2">
                <x-champ name="famille[{{ $i }}][name]" label="Nom et prénom" :value="$valeurs[$i]['name'] ?? null" data-nom autocomplete="off" />
                <x-liste name="famille[{{ $i }}][relation]" label="Lien" :options="['conjoint' => 'Conjoint(e)', 'enfant' => 'Enfant']" :value="$valeurs[$i]['relation'] ?? ($i === 0 ? 'conjoint' : 'enfant')" />
                <x-champ name="famille[{{ $i }}][birth_date]" type="date" label="Date de naissance" :value="$valeurs[$i]['birth_date'] ?? null" />
                <x-liste name="famille[{{ $i }}][sex]" label="Sexe" :options="['F' => 'F', 'M' => 'M']" vide="—" :value="$valeurs[$i]['sex'] ?? null" />
            </div>
        </div>
    @endfor
    <div><button type="button" class="btn btn--secondaire" data-ajouter hidden>+ Ajouter un enfant</button></div>
</div>
