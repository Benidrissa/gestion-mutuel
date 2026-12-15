<x-layouts.gestion titre="Paiements">
    <div class="pagehead"><div><h1>Paiements</h1><p>Seul un compte de gestion peut enregistrer un paiement. Le solde de l'adhérent se met à jour aussitôt.</p></div></div>
    @if(session('recu'))<p><a href="{{ route('gestion.paiements.recu', session('recu')) }}" class="btn btn--secondaire">Imprimer le reçu</a></p>@endif
    <x-erreurs />
    <div class="grid2">
        <section class="card">
            <h2>Enregistrer un paiement</h2>
            @if(! $adherent)
                <form method="get" action="{{ route('gestion.paiements.index') }}" class="form" role="search">
                    <x-champ name="q" label="Adhérent" :value="$q" placeholder="Nom, matricule ou téléphone" hint="Cherchez l'adhérent, puis choisissez-le dans la liste." />
                    <button type="submit" class="btn btn--secondaire">Chercher</button>
                </form>
                @if($q !== '')
                    <div class="liste-liens">
                        @forelse($resultats as $r)
                            <a href="{{ route('gestion.paiements.index', ['adherent' => $r->id]) }}"><span><span class="titre">{{ $r->nom_complet }}</span><span class="sous">{{ $r->matricule }} · {{ $r->status->libelle() }}</span></span><span class="fleche" aria-hidden="true">→</span></a>
                        @empty
                            <p class="vide">Aucun adhérent ne correspond à « {{ $q }} ».</p>
                        @endforelse
                    </div>
                @endif
            @else
                <div class="card card--doux card--serre">
                    <strong>{{ $adherent->nom_complet }} — {{ $adherent->matricule }}</strong>
                    <span class="muted small">{{ $adherent->status->libelle() }} · solde {{ fcfa($situation->solde) }}@if($situation->arrieres) · arriérés {{ fcfa($situation->arrieres) }}@endif @if($situation->fraisInitialDu) · frais initial dû {{ fcfa($situation->fraisInitialDu) }}@endif</span>
                    <a href="{{ route('gestion.paiements.index') }}" class="small">Choisir un autre adhérent</a>
                </div>
                @can('operations.saisir')
                    <form method="post" action="{{ route('gestion.paiements.store') }}" class="form" data-confirmer="Enregistrer ce paiement ?">
                        @csrf
                        <input type="hidden" name="adherent_id" value="{{ $adherent->id }}">
                        <div class="fields fields--2">
                            <x-liste name="purpose" label="Objet" :options="$objets" :value="$objetPropose" required />
                            @if($appelsOuverts->isNotEmpty())
                                <x-liste name="call_id" label="Appel concerné" :options="$appelsOuverts->mapWithKeys(fn ($l) => [$l['appel']->id => $l['appel']->reference.' — reste '.fcfa($l['reste'])])->all()" vide="—" :value="$appelsOuverts->first()['appel']->id" />
                            @endif
                            <x-champ name="amount" id="montant-paiement" label="Montant reçu (F)" required inputmode="numeric" autocomplete="off" :value="$situation->resteAPayer() ?: null" />
                            <x-liste name="method" label="Mode de paiement" :options="$modes" required />
                            <x-champ name="paid_on" type="date" label="Date" required :value="now()->toDateString()" />
                            <x-champ name="external_reference" label="Référence ou n° de reçu" placeholder="facultatif" hint="Ex. référence de la transaction mobile money." />
                        </div>
                        <x-champ name="note" label="Note (facultatif)" />
                        <button type="submit" class="btn btn--plein">Enregistrer le paiement</button>
                    </form>
                @endcan
            @endif
        </section>

        <div class="col col--etroite">
            @if($adherent)
                <section class="card" data-apercu-paiement="montant-paiement" data-solde="{{ $situation->solde }}">
                    <h2>Effet sur le compte</h2>
                    <div class="table-wrap">
                        <table class="t t--petite">
                            <thead><tr><th scope="col">Élément</th><th scope="col" class="r">Montant</th></tr></thead>
                            <tbody>
                                <tr><td>Solde avant paiement</td><td data-label="Montant" class="r {{ $situation->solde < 0 ? 'negatif' : '' }}">{{ fcfa($situation->solde) }}</td></tr>
                                <tr><td>Ce paiement</td><td data-label="Montant" class="r" data-p-montant>{{ fcfa($situation->resteAPayer()) }}</td></tr>
                            </tbody>
                            <tfoot><tr><td>Solde après paiement</td><td data-label="Montant" class="r" data-p-apres>{{ fcfa($situation->solde + $situation->resteAPayer()) }}</td></tr></tfoot>
                        </table>
                    </div>
                    <p class="note">Il recevra une notification « Paiement reçu ».</p>
                </section>
            @endif
            <p class="muted small">Règle d'affectation : un paiement règle d'abord les arriérés les plus anciens, puis l'appel en cours ; le surplus devient une avance, déduite du prochain appel.</p>
        </div>
    </div>

    <section class="card">
        <h2>Derniers paiements</h2>
        <div class="table-wrap">
            <table class="t">
                <thead><tr><th scope="col">Adhérent</th><th scope="col">Date</th><th scope="col">Objet</th><th scope="col">Mode</th><th scope="col" class="r">Montant</th><th scope="col">Reçu</th></tr></thead>
                <tbody>
                    @forelse($derniers as $p)
                        <tr class="{{ $p->estAnnule() ? 'annule' : '' }}">
                            <td><a href="{{ route('gestion.adherents.show', $p->adherent) }}">{{ $p->adherent->nom_complet }}</a></td>
                            <td data-label="Date">{{ date_fr($p->paid_on) }}</td>
                            <td data-label="Objet">{{ $p->purpose->libelle() }}@if($p->call) {{ $p->call->reference }}@endif</td>
                            <td data-label="Mode">{{ $p->method->libelle() }}</td>
                            <td data-label="Montant" class="r montant">{{ fcfa($p->amount) }}@if($p->estAnnule()) <x-badge type="neutre">Annulé</x-badge>@endif</td>
                            <td data-label="Reçu"><a href="{{ route('gestion.paiements.recu', $p) }}">{{ $p->receipt_number }}</a></td>
                        </tr>
                    @empty
                        <tr><td class="vide-cell">Aucun paiement.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $derniers->links() }}
    </section>
</x-layouts.gestion>
