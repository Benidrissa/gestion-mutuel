<x-layouts.gestion titre="Adhérents">
    <div class="pagehead">
        <div><h1>Adhérents</h1><p>{{ pluriel($total, 'adhérent principal', 'adhérents principaux') }} · {{ pluriel($personnes, 'personne déclarée', 'personnes déclarées') }}</p></div>
        <div class="actions">
            @can('operations.saisir')<a href="{{ route('gestion.adhesions.create') }}" class="btn">Nouvelle adhésion</a>@endcan
            @can('operations.saisir')<a href="{{ route('gestion.reprise.index') }}" class="btn btn--secondaire">Importer (Excel)</a>@endcan
            @can('admin')<a href="{{ route('gestion.adherents.export') }}" class="btn btn--secondaire">Exporter (Excel)</a>@endcan
        </div>
    </div>
    <form method="get" action="{{ route('gestion.adherents.index') }}" class="form" role="search">
        <input type="hidden" name="filtre" value="{{ $filtre }}">
        <div class="field">
            <label for="q">Rechercher</label>
            <input id="q" name="q" type="search" class="input" value="{{ $q }}" placeholder="Nom, matricule ou téléphone (actuel ou ancien)">
        </div>
    </form>
    <nav class="filtres" aria-label="Filtrer par statut">
        @foreach($filtres as $cle => $libelle)
            <a class="filtre" href="{{ route('gestion.adherents.index', ['filtre' => $cle, 'q' => $q ?: null]) }}" @if($filtre === $cle) aria-current="true" @endif>{{ $libelle }} ({{ $comptes[$cle] }})</a>
        @endforeach
    </nav>
    <div class="table-wrap">
        <table class="t">
            <thead><tr><th scope="col">Adhérent principal</th><th scope="col">Matricule</th><th scope="col" class="r">Positions</th><th scope="col">Statut</th><th scope="col" class="r">Solde</th><th scope="col">Fin de carence</th></tr></thead>
            <tbody>
                @forelse($adherents as $a)
                    <tr>
                        <td><a href="{{ route('gestion.adherents.show', $a) }}">{{ $a->nom_complet }}</a></td>
                        <td data-label="Matricule">{{ $a->matricule }}</td>
                        <td data-label="Positions" class="r">{{ $a->active_persons_count }}</td>
                        <td data-label="Statut">
                            @if(($arrieres[$a->id] ?? 0) > 0 && $a->status !== \App\Enums\StatutAdherent::Decede)<x-badge type="alert">En retard</x-badge>@else<x-statut :valeur="$a->status" />@endif
                        </td>
                        <td data-label="Solde" class="r {{ ($soldes[$a->id] ?? 0) < 0 ? 'negatif' : '' }}">{{ fcfa($soldes[$a->id] ?? 0) }}</td>
                        <td data-label="Fin de carence">{{ date_fr($a->waiting_ends_on) }}</td>
                    </tr>
                @empty
                    <tr><td class="vide-cell">Aucun adhérent ne correspond.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="muted small">Affichage de {{ $adherents->count() }} sur {{ $adherents->total() }} · le nom ouvre la fiche.</p>
    {{ $adherents->links() }}
</x-layouts.gestion>
