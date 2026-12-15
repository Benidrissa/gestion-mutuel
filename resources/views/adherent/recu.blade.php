<x-layouts.adherent :titre="'Reçu '.$paiement->receipt_number">
    <a href="{{ route('espace.cotisations') }}" class="retour no-print">← Retour à mes cotisations</a>
    @include('partials.recu')
</x-layouts.adherent>
