<x-layouts.gestion titre="Journal des saisies">
    <div class="pagehead"><div><h1>Journal des saisies</h1><p>Toute création, modification ou suppression faite par un compte de gestion : qui, quand, quoi, avant, après. Aucun code PIN ni secret n'y figure.</p></div></div>
    <form method="get" action="{{ route('gestion.journal') }}" class="fields fields--2">
        <x-champ name="action" label="Action (début du nom)" :value="$action" placeholder="ex. paiement, adherent.statut" />
        <x-liste name="par" label="Saisi par" :options="$comptes" vide="Tous les comptes" :value="$par ?: null" />
        <div><button type="submit" class="btn btn--secondaire">Filtrer</button></div>
    </form>
    <div class="table-wrap">
        <table class="t">
            <thead><tr><th scope="col">Action</th><th scope="col">Date</th><th scope="col">Compte</th><th scope="col">Objet</th><th scope="col">Détail</th></tr></thead>
            <tbody>
                @forelse($lignes as $l)
                    <tr>
                        <td>{{ \App\Support\LibellesJournal::operation($l) }}<br><span class="muted small">{{ $l->action }}</span></td>
                        <td data-label="Date" class="nowrap">{{ dateheure_fr($l->created_at) }}</td>
                        <td data-label="Compte">{{ $l->user?->name ?? 'Automatique' }}</td>
                        <td data-label="Objet">{{ $l->subject_type ? $l->subject_type.' #'.$l->subject_id : '—' }}</td>
                        <td data-label="Détail">
                            @if($l->reason)<strong>Motif :</strong> {{ $l->reason }}<br>@endif
                            @if($l->old_values || $l->new_values)
                                <details class="depliant"><summary>Avant / après</summary>
                                    <span class="small"><strong>Avant :</strong> {{ json_encode($l->old_values, JSON_UNESCAPED_UNICODE) }}<br><strong>Après :</strong> {{ json_encode($l->new_values, JSON_UNESCAPED_UNICODE) }}</span>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="vide-cell">Aucune ligne.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $lignes->links() }}
</x-layouts.gestion>
