@php
    $statuts = collect($rapport?->statuts ?? [])->map(fn ($n, $s) => \App\Enums\StatutAdherent::from($s)->libelle().' : '.nombre($n))->implode(' · ');
    $limite = 200;
@endphp
<x-layouts.gestion titre="Reprise des données">
    <div class="pagehead">
        <div>
            <h1>Reprise des données</h1>
            <p>Importez en une fois les adhérents déjà inscrits sur papier ou dans un ancien fichier, avec leurs personnes déclarées et leur solde d’ouverture.</p>
        </div>
    </div>
    <x-erreurs />

    <div class="grid2">
        <section class="card">
            <div class="section-titre"><span class="numero">1</span><h2>Remplir le modèle Excel</h2></div>
            <p>Le modèle a trois feuilles : « Lisez-moi » explique chaque colonne, « Adhérents » reçoit une ligne par adhérent principal, « Personnes » une ligne par personne déclarée (conjoint, enfant, autre).</p>
            <ul class="check-list">
                <li><span class="ok" aria-hidden="true">✓</span><span>Gardez le matricule des reçus et des cartes (MCSD-0042) : c’est lui qui relie une personne à son adhérent.</span></li>
                <li><span class="ok" aria-hidden="true">✓</span><span>Dates au format jj/mm/aaaa, téléphones avec le 0 du début.</span></li>
                <li><span class="ok" aria-hidden="true">✓</span><span>Solde d’ouverture : négatif pour une dette (-3000), positif pour une avance (2000).</span></li>
                <li><span class="ok" aria-hidden="true">✓</span><span>Les frais initiaux sont considérés comme payés ; la carence part de la date d’adhésion.</span></li>
            </ul>
            <div class="actions">
                <a href="{{ route('gestion.reprise.modele') }}" class="btn btn--secondaire">Télécharger le modèle Excel</a>
            </div>
        </section>

        <section class="card">
            <div class="section-titre"><span class="numero">2</span><h2>Vérifier le fichier</h2></div>
            <form method="post" action="{{ route('gestion.reprise.verifier') }}" enctype="multipart/form-data" class="form">
                @csrf
                <x-champ name="fichier" type="file" label="Classeur rempli" required accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    hint="Format .xlsx, 5 Mo et {{ nombre($max) }} lignes par feuille au plus. Rien n’est enregistré à cette étape." />
                <button type="submit" class="btn">Vérifier le fichier</button>
            </form>
        </section>
    </div>

    @if($rapport)
        <section class="card" id="verification" aria-labelledby="titre-verification">
            <div class="section-titre"><span class="numero">3</span><h2 id="titre-verification">Vérifier le résumé, puis importer</h2></div>
            <p class="muted small">Fichier « {{ $depot['nom'] }} », déposé le {{ dateheure_fr($depot['depose']) }}.</p>

            @if($rapport->erreurs)
                <p class="note note--alert">
                    <strong>{{ pluriel(count($rapport->erreurs), 'erreur') }} : rien ne peut être importé.</strong>
                    Corrigez le classeur, enregistrez-le, puis déposez-le de nouveau (étape 2).
                </p>
                <div class="table-wrap">
                    <table class="t">
                        <caption class="sr-only">Erreurs à corriger</caption>
                        <thead><tr><th scope="col">Problème</th><th scope="col">Feuille</th><th scope="col" class="r">Ligne</th></tr></thead>
                        <tbody>
                            @foreach(array_slice($rapport->erreurs, 0, $limite) as $e)
                                <tr>
                                    <td>{{ \Illuminate\Support\Str::ucfirst($e['message']) }}</td>
                                    <td data-label="Feuille">{{ $e['feuille'] ?? '—' }}</td>
                                    <td data-label="Ligne" class="r">{{ $e['ligne'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if(count($rapport->erreurs) > $limite)
                    <p class="muted small">… et {{ pluriel(count($rapport->erreurs) - $limite, 'autre erreur', 'autres erreurs') }}, affichées quand les premières seront corrigées.</p>
                @endif
            @else
                <p class="note note--ok">Le fichier est correct. Comparez ce résumé avec vos registres avant d’importer.</p>
                <dl class="infos">
                    <dt>Adhérents à créer</dt>
                    <dd>{{ nombre($rapport->adherents) }}@if($statuts) ({{ $statuts }})@endif</dd>
                    @if($rapport->adherents > 0)
                        <dt>Matricules</dt>
                        <dd>{{ nombre($rapport->adherents - $rapport->sansMatricule) }} repris du fichier · {{ pluriel($rapport->sansMatricule, 'attribué', 'attribués') }} par le site</dd>
                    @endif
                    <dt>Personnes déclarées</dt>
                    <dd>{{ nombre($rapport->personnes) }} (en plus des adhérents principaux)</dd>
                    <dt>Dettes d’ouverture</dt>
                    <dd>{{ pluriel($rapport->dettes, 'adhérent') }} · {{ fcfa($rapport->totalDettes) }} en tout</dd>
                    <dt>Avances d’ouverture</dt>
                    <dd>{{ pluriel($rapport->avances, 'adhérent') }} · {{ fcfa($rapport->totalAvances) }} en tout</dd>
                </dl>
            @endif

            @if($rapport->avertissements)
                <h3>À vérifier ({{ nombre(count($rapport->avertissements)) }})</h3>
                <p class="muted small">Ces points n’empêchent pas l’import : vérifiez qu’il ne s’agit pas d’un doublon ou d’une erreur de saisie.</p>
                <div class="table-wrap">
                    <table class="t">
                        <caption class="sr-only">Points à vérifier</caption>
                        <thead><tr><th scope="col">Point à vérifier</th><th scope="col">Feuille</th><th scope="col" class="r">Ligne</th></tr></thead>
                        <tbody>
                            @foreach(array_slice($rapport->avertissements, 0, $limite) as $a)
                                <tr>
                                    <td>{{ \Illuminate\Support\Str::ucfirst($a['message']) }}</td>
                                    <td data-label="Feuille">{{ $a['feuille'] ?? '—' }}</td>
                                    <td data-label="Ligne" class="r">{{ $a['ligne'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="actions">
                @if($rapport->pret())
                    <form method="post" action="{{ route('gestion.reprise.importer') }}" data-confirmer="Importer {{ $rapport->resume() }} ? Un import ne s’annule pas.">
                        @csrf
                        <input type="hidden" name="empreinte" value="{{ $depot['empreinte'] }}">
                        <button type="submit" class="btn">Importer {{ $rapport->resume() }}</button>
                    </form>
                @endif
                <form method="post" action="{{ route('gestion.reprise.annuler') }}">
                    @csrf
                    <button type="submit" class="btn btn--secondaire">Retirer ce fichier</button>
                </form>
            </div>
            @if($rapport->pret())
                <p class="muted small">Chaque création est inscrite au journal des saisies. Ensuite, ouvrez l’espace en ligne des adhérents depuis leur fiche (Accès en ligne).</p>
            @endif
        </section>
    @endif
</x-layouts.gestion>
