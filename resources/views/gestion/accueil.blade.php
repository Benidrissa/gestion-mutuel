<x-layouts.gestion titre="Tableau de bord">
    <div class="pagehead">
        <div><h1>Tableau de bord</h1><p>Situation au {{ date_fr(now()) }}</p></div>
        @can('operations.saisir')
            <div class="actions">
                <a href="{{ route('gestion.adhesions.create') }}" class="btn">Nouvelle adhésion</a>
                <a href="{{ route('gestion.paiements.index') }}" class="btn btn--secondaire">Enregistrer un paiement</a>
            </div>
        @endcan
    </div>
    <div class="stats">
        <x-stat lib="Adhérents principaux" :val="nombre($adherents)" :det="'dont '.nombre($actifs).' actifs'" />
        <x-stat lib="Personnes déclarées" :val="nombre($personnes)" det="positions actives" />
        <x-stat lib="Cas de deuil assistés" :val="nombre($casAssistes)" :det="fcfa($montantVerse).' versés'" />
        <x-stat lib="Arriérés cumulés" :val="fcfa($arrieresTotal)" :negatif="$arrieresTotal > 0" :det="pluriel($arrieresNombre, 'adhérent')" />
    </div>
    <div class="grid2">
        <section class="card">
            @if($appel)
                <div class="card-head">
                    <div><h2>Appel en cours : {{ $appel->reference }}</h2><p>Décès déclaré le {{ date_fr($appel->death->died_on) }} · appui de {{ fcfa($appel->death->support_amount) }}</p></div>
                    <x-statut :valeur="$appel->status" />
                </div>
                <div class="progress">
                    <div class="progress-head"><span><strong>{{ fcfa($statsAppel['collecte']) }}</strong> collectés sur {{ fcfa($statsAppel['attendu']) }}</span><span class="strong">{{ $statsAppel['taux'] }} %</span></div>
                    <progress class="barre-progres" max="100" value="{{ $statsAppel['taux'] }}" aria-label="{{ $statsAppel['taux'] }} % collectés">{{ $statsAppel['taux'] }} %</progress>
                    <span class="muted small">{{ pluriel($statsAppel['a_jour'], 'adhérent à jour', 'adhérents à jour') }}, {{ pluriel($statsAppel['restants'], 'restant') }} · date limite {{ date_fr($appel->due_on) }}</span>
                </div>
                <div><a href="{{ route('gestion.deces.index') }}" class="btn btn--secondaire">Voir l’appel</a></div>
            @else
                <h2>Aucun appel en cours</h2>
                <p class="muted">Un appel se lance après l’enregistrement d’un décès.</p>
            @endif
        </section>
        <section class="card card--serre">
            <h2>À traiter</h2>
            <div class="liste-liens">
                @forelse($aTraiter as $t)
                    <a href="{{ $t['lien'] }}"><span><span class="titre">{{ $t['titre'] }}</span><span class="sous">{{ $t['aide'] }}</span></span><span class="fleche" aria-hidden="true">→</span></a>
                @empty
                    <p class="vide">Rien à traiter pour le moment.</p>
                @endforelse
            </div>
        </section>
    </div>
    <h2>Dernières opérations</h2>
    <div class="table-wrap">
        <table class="t">
            <thead><tr><th scope="col">Opération</th><th scope="col">Date</th><th scope="col">Concerne</th><th scope="col">Saisi par</th></tr></thead>
            <tbody>
                @forelse($operations as $o)
                    <tr><td>{{ $o['operation'] }}</td><td data-label="Date">{{ date_fr($o['date']) }}</td><td data-label="Concerne">{{ $o['concerne'] }}</td><td data-label="Saisi par">{{ $o['par'] }}</td></tr>
                @empty
                    <tr><td class="vide-cell">Aucune opération enregistrée.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.gestion>
