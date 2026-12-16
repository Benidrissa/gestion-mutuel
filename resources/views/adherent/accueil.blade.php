<x-layouts.adherent titre="Tableau de bord">
    <div class="pagehead">
        <div>
            <h1>Bonjour, {{ $adherent->nom_complet }}</h1>
            <p>Matricule {{ $adherent->matricule }} · @if($adherent->status === \App\Enums\StatutAdherent::Actif) membre actif depuis le {{ date_fr($actifDepuis ?? $adherent->waiting_ends_on) }} @else {{ mb_strtolower($adherent->status->libelle()) }} @endif</p>
        </div>
    </div>

    @if($courant)
        <section class="bandeau" aria-labelledby="contribution">
            <div>
                <div class="lib" id="contribution">Contribution attendue</div>
                <div class="grand">Il vous reste {{ fcfa($courant['reste']) }} à payer avant le {{ date_fr($courant['appel']->due_on) }}@if($detail['jours'] >= 0), soit dans {{ pluriel($detail['jours'], 'jour') }}@else (date limite passée)@endif.</div>
                @php
                    $calcul = "Appel {$courant['appel']->reference}, lancé le ".date_fr($courant['appel']->launched_on).' après un décès : '
                        .$detail['positions'].' positions × '.fcfa($courant['appel']->amount_per_position).' = '.fcfa($courant['du']);
                    if ($detail['avance_deduite'] > 0) { $calcul .= ', moins votre avance de '.fcfa($detail['avance_deduite']); }
                    if ($courant['paye'] - $detail['avance_deduite'] > 0) { $calcul .= ', moins '.fcfa($courant['paye'] - $detail['avance_deduite']).' déjà payés'; }
                @endphp
                <div class="detail">{{ $calcul }}.</div>
            </div>
            <a href="{{ route('espace.cotisations') }}" class="btn btn--secondaire">Voir le détail</a>
        </section>
    @elseif($situation->fraisInitialDu > 0)
        <section class="bandeau">
            <div><div class="lib">Frais initial</div><div class="grand">Il reste {{ fcfa($situation->fraisInitialDu) }} à payer pour votre frais initial.</div><div class="detail">Votre carence commencera le jour où il sera payé en totalité.</div></div>
        </section>
    @else
        <section class="bandeau bandeau--ok"><div><div class="lib">Vous êtes à jour</div><div class="grand">Aucune contribution en attente.</div></div></section>
    @endif

    <div class="stats">
        <x-stat lib="Mon solde" :val="fcfa($situation->solde)" :negatif="$situation->solde < 0" :det="$situation->solde < 0 ? 'Montant restant à payer' : ($situation->solde > 0 ? 'Avance' : 'À jour')" />
        <x-stat lib="Contribution en cours" :val="fcfa($situation->contributionEnCours)" :det="$courant ? $detail['positions'].' positions × '.fcfa($courant['appel']->amount_per_position) : 'Aucun appel en cours'" />
        <x-stat lib="Avance disponible" :val="fcfa($situation->avance)" det="Déduite du prochain appel" />
        <x-stat lib="Arriérés" :val="fcfa($situation->arrieres)" :negatif="$situation->arrieres > 0" :det="$situation->arrieres > 0 ? 'Appels antérieurs non soldés' : 'Aucun appel antérieur impayé'" />
    </div>

    <div class="grid2">
        <section class="card">
            <div class="card-head"><h2>Dernières notifications</h2><a href="{{ route('espace.notifications') }}">Tout voir</a></div>
            <div>
                @forelse($notifications as $n)
                    <div class="notif {{ $n->read_at ? '' : 'notif--nonlu' }}">
                        <div class="notif-head"><span class="notif-titre">@if(! $n->read_at)<span class="sr-only">Non lu : </span>@endif{{ $n->rendered_subject }}</span><span class="notif-date">{{ date_fr($n->created_at) }}</span></div>
                    </div>
                @empty
                    <p class="vide">Aucune notification pour le moment.</p>
                @endforelse
            </div>
        </section>
        <div class="col col--etroite">
            <section class="card">
                <h2>Mon adhésion</h2>
                <dl class="infos">
                    <dt>Statut</dt><dd><x-statut :valeur="$adherent->status" /></dd>
                    <dt>Personnes déclarées</dt><dd>{{ pluriel($positions, 'position') }}</dd>
                    <dt>Fin de carence</dt><dd>{{ date_fr($adherent->waiting_ends_on) }}</dd>
                    <dt>Ayant droit</dt><dd>{{ $adherent->currentBeneficiary?->name ?? '—' }}</dd>
                </dl>
                <a href="{{ route('espace.personnes') }}">Voir mes personnes déclarées</a>
            </section>
            <section class="card card--doux">
                <h2>Comment payer ?</h2>
                <p class="muted">{{ $commentPayer }}</p>
            </section>
            @if($documents->isNotEmpty())
                <section class="card">
                    <h2>Documents de la mutuelle</h2>
                    <ul class="docs">
                        @foreach($documents as $document)
                            <li><a href="{{ route('espace.documents.telecharger', $document) }}">
                                <span class="doc-titre">{{ $document->title }}</span>
                                <span class="doc-info">{{ $document->type() }}, {{ $document->taille() }}@if($document->visibility === \App\Enums\VisibiliteDocument::Adherents) · réservé aux adhérents @endif</span>
                            </a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-layouts.adherent>
