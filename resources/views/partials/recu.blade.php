{{-- Reçu imprimable (CSS d'impression) : pas de générateur PDF payant. --}}
<article class="recu">
    <div class="recu-head">
        <div class="brand">@include('partials.logo')<span class="brand-name"><strong>MCSD</strong><span class="small muted">{{ config('mcsd.nom') }}</span></span></div>
        <div class="right"><strong>Reçu n° {{ $paiement->receipt_number }}</strong><br><span class="muted small">du {{ date_fr($paiement->paid_on) }}</span></div>
    </div>
    @if($paiement->estAnnule())
        <p class="note note--alert"><strong>PAIEMENT ANNULÉ</strong> le {{ date_fr($paiement->cancelled_at) }}@if($paiement->annulePar) par {{ $paiement->annulePar->name }}@endif. Motif : {{ $paiement->cancel_reason }}</p>
    @endif
    <table>
        <tr><td>Adhérent</td><td>{{ $paiement->adherent->nom_complet }}</td></tr>
        <tr><td>Matricule</td><td>{{ $paiement->adherent->matricule }}</td></tr>
        <tr><td>Objet</td><td>{{ $paiement->purpose->libelle() }}@if($paiement->call) — appel {{ $paiement->call->reference }}@endif</td></tr>
        <tr><td>Mode de paiement</td><td>{{ $paiement->method->libelle() }}</td></tr>
        @if($paiement->external_reference)<tr><td>Référence</td><td>{{ $paiement->external_reference }}</td></tr>@endif
        <tr><td>Montant reçu</td><td class="{{ $paiement->estAnnule() ? 'barre' : '' }}">{{ fcfa($paiement->amount) }}</td></tr>
        @if($paiement->auteur)<tr><td>Enregistré par</td><td>{{ $paiement->auteur->name }}</td></tr>@endif
    </table>
    <p class="muted small">Le solde de l'adhérent est consultable dans son espace membre. Ce reçu est établi par la mutuelle ; conservez-le.</p>
    <p class="no-print"><button type="button" class="btn btn--secondaire" data-imprimer>Imprimer</button></p>
</article>
