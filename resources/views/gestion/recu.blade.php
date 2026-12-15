<x-layouts.gestion :titre="'Reçu '.$paiement->receipt_number">
    <a href="{{ route('gestion.paiements.index', ['adherent' => $paiement->adherent_id]) }}" class="retour no-print">← Retour aux paiements</a>
    @include('partials.recu')
    @can('cancel', $paiement)
        <section class="card no-print">
            <h2>Annuler ce paiement</h2>
            <p class="muted small">Réservé à l'administrateur principal. Le paiement reste visible, barré, avec son motif ; l'annulation est inscrite au journal.</p>
            <x-erreurs />
            <form method="post" action="{{ route('gestion.paiements.annuler', $paiement) }}" class="form" data-confirmer="Annuler le paiement {{ $paiement->receipt_number }} de {{ fcfa($paiement->amount) }} ?">
                @csrf
                <x-champ name="cancel_reason" label="Motif de l'annulation" required placeholder="ex. saisi deux fois par erreur" />
                <button type="submit" class="btn btn--danger">Annuler le paiement</button>
            </form>
        </section>
    @endcan
</x-layouts.gestion>
