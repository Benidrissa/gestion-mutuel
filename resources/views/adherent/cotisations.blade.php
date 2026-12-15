<x-layouts.adherent titre="Mes cotisations">
    <div class="pagehead"><div><h1>Mes cotisations</h1><p>Suivi de vos contributions aux appels de solidarité et de votre solde.</p></div></div>
    <div class="stats">
        <x-stat lib="Solde actuel" :val="fcfa($situation->solde)" :negatif="$situation->solde < 0" :det="$situation->solde < 0 ? 'Montant restant à payer' : ($situation->solde > 0 ? 'Avance' : 'À jour')" />
        <x-stat lib="Arriérés" :val="fcfa($situation->arrieres)" :negatif="$situation->arrieres > 0" :det="$situation->arrieres > 0 ? 'Appels dont la date limite est passée' : 'Aucun appel antérieur impayé'" />
        <x-stat lib="Avance disponible" :val="fcfa($situation->avance)" det="Déduite du prochain appel" />
    </div>
    <section class="card">
        <h2>Appels de contribution</h2>
        <div class="table-wrap">
            <table class="t">
                <thead><tr><th scope="col">Appel</th><th scope="col">Lancé le</th><th scope="col">Date limite</th><th scope="col" class="r">Dû</th><th scope="col" class="r">Payé</th><th scope="col" class="r">Reste</th><th scope="col">Statut</th></tr></thead>
                <tbody>
                    @forelse($appels as $l)
                        <tr><td>{{ $l['appel']->reference }}</td><td data-label="Lancé le">{{ date_fr($l['appel']->launched_on) }}</td><td data-label="Date limite">{{ date_fr($l['appel']->due_on) }}</td><td data-label="Dû" class="r">{{ fcfa($l['du']) }}</td><td data-label="Payé" class="r">{{ fcfa($l['paye']) }}</td><td data-label="Reste" class="r">{{ fcfa($l['reste']) }}</td><td data-label="Statut"><x-badge :type="$l['badge']">{{ $l['statut'] }}</x-badge></td></tr>
                    @empty
                        <tr><td class="vide-cell">Aucun appel de contribution pour le moment.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section class="card">
        <div><h2>Relevé de compte</h2><p class="muted small">Chaque ligne montre le solde après l'opération. Un solde négatif est un montant à payer.</p></div>
        <div class="table-wrap">
            <table class="t">
                <thead><tr><th scope="col">Opération</th><th scope="col">Date</th><th scope="col" class="r">Débit</th><th scope="col" class="r">Crédit</th><th scope="col" class="r">Solde</th></tr></thead>
                <tbody>
                    @foreach($releve as $ligne)
                        @php $e = $ligne['entree']; $annule = $e->type === \App\Enums\TypeMouvement::Paiement && $e->payment?->estAnnule(); @endphp
                        <tr class="{{ $annule ? 'annule' : '' }}">
                            <td>{{ $e->label }}@if($e->payment && $e->type === \App\Enums\TypeMouvement::Paiement) · <a href="{{ route('espace.recu', $e->payment) }}">reçu {{ $e->payment->receipt_number }}</a>@endif @if($annule) <x-badge type="neutre">Annulé</x-badge>@endif</td>
                            <td data-label="Date">{{ date_fr($e->entry_date) }}</td>
                            <td data-label="Débit" class="r montant">{{ $e->debit ? fcfa($e->debit) : '' }}</td>
                            <td data-label="Crédit" class="r montant">{{ $e->credit ? fcfa($e->credit) : '' }}</td>
                            <td data-label="Solde" class="r {{ $ligne['solde'] < 0 ? 'negatif' : '' }}">{{ fcfa($ligne['solde']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.adherent>
