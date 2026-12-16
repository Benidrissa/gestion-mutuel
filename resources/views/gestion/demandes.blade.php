<x-layouts.gestion titre="Demandes d’adhésion" :fil="$demande ? [['Demandes en ligne', route('gestion.demandes.index')], [$demande->nom_complet.' · '.$demande->reference]] : null">
    <div class="pagehead"><div><h1>Demandes d’adhésion en ligne</h1><p>Une demande reste en attente tant qu’un gestionnaire ne l’a pas validée.</p></div></div>
    <nav class="filtres" aria-label="Filtrer les demandes">
        @foreach($filtres as $cle => $libelle)
            <a class="filtre" href="{{ route('gestion.demandes.index', ['filtre' => $cle]) }}" @if($filtre === $cle) aria-current="true" @endif>{{ $libelle }} ({{ $comptes[$cle] }})</a>
        @endforeach
    </nav>
    <div class="grid2">
        <div class="col">
            <div class="table-wrap">
                <table class="t">
                    <thead><tr><th scope="col">Demandeur</th><th scope="col">Référence</th><th scope="col">Téléphone</th><th scope="col" class="r">Positions</th><th scope="col">Reçue le</th><th scope="col">Statut</th></tr></thead>
                    <tbody>
                        @forelse($demandes as $d)
                            <tr>
                                <td><a href="{{ route('gestion.demandes.show', $d) }}">{{ $d->nom_complet }}</a></td>
                                <td data-label="Référence">{{ $d->reference }}</td>
                                <td data-label="Téléphone">{{ tel($d->phone) }}</td>
                                <td data-label="Positions" class="r">{{ $d->positions }}</td>
                                <td data-label="Reçue le">{{ date_fr($d->created_at) }}</td>
                                <td data-label="Statut"><x-statut :valeur="$d->status" /></td>
                            </tr>
                        @empty
                            <tr><td class="vide-cell">Aucune demande.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $demandes->links() }}
        </div>

        @if($demande)
            @php $a = $demande->data['adherent'] ?? []; $checks = $demande->checks ?? []; @endphp
            <div class="col">
                <section class="card">
                    <div class="card-head">
                        <div><h2>Demande {{ $demande->reference }}</h2><p>Reçue en ligne le {{ dateheure_fr($demande->created_at) }}</p></div>
                        <x-statut :valeur="$demande->status" />
                    </div>
                    <dl class="infos">
                        <dt>Demandeur</dt><dd>{{ $demande->nom_complet }} · {{ $a['sex'] ?? '—' }} · né(e) le {{ date_fr($a['birth_date'] ?? null) }}</dd>
                        <dt>Téléphone principal</dt><dd>{{ tel($demande->phone) }}</dd>
                        <dt>Second numéro</dt><dd>{{ tel($a['second_phone'] ?? null) }}</dd>
                        <dt>E-mail</dt><dd>{{ $a['email'] ?? 'non renseigné' }}</dd>
                        <dt>Quartier</dt><dd>{{ $a['neighbourhood'] ?? '—' }}</dd>
                        <dt>Ayant droit</dt><dd>{{ $demande->data['beneficiary']['name'] ?? '—' }} · {{ $demande->data['beneficiary']['relation'] ?? '' }}</dd>
                        @if($demande->missing_note)<dt>Complément demandé</dt><dd>{{ $demande->missing_note }}</dd>@endif
                        @if($demande->refusal_reason)<dt>Motif du refus</dt><dd>{{ $demande->refusal_reason->libelle() }}@if($demande->internal_comment) — {{ $demande->internal_comment }}@endif</dd>@endif
                    </dl>
                    <div class="table-wrap">
                        <table class="t t--petite">
                            <thead><tr><th scope="col">Personne déclarée</th><th scope="col">Lien</th><th scope="col">Naissance</th></tr></thead>
                            <tbody>
                                <tr><td>{{ $demande->nom_complet }}</td><td data-label="Lien">Adhérent principal</td><td data-label="Naissance">{{ date_fr($a['birth_date'] ?? null) }}</td></tr>
                                @foreach($demande->data['persons'] ?? [] as $p)
                                    <tr><td>{{ $p['name'] }}</td><td data-label="Lien">{{ $p['relation'] === 'autre' ? ($p['relation_detail'] ?? 'Autre') : \App\Enums\Relation::from($p['relation'])->libelle() }}</td><td data-label="Naissance">{{ date_fr($p['birth_date'] ?? null) }}</td></tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><td>Frais initial estimé</td><td></td><td data-label="Montant">{{ fcfa($detail['frais']) }}</td></tr></tfoot>
                        </table>
                    </div>
                    @if($detail['doublons'] === [])
                        <p class="note note--ok">Contrôle des doublons : aucun adhérent avec ce numéro (actuel ou ancien) ni ce nom et cette date de naissance.</p>
                    @else
                        <div class="note note--alert"><strong>Doublon possible :</strong><ul>@foreach($detail['doublons'] as $alerte)<li>{{ $alerte }}</li>@endforeach</ul></div>
                    @endif
                </section>

                @if($demande->status->estATraiter())
                    @can('operations.saisir')
                        <section class="card">
                            <h2>Vérifications avant validation</h2>
                            <form method="post" action="{{ route('gestion.demandes.verifications', $demande) }}" class="form">
                                @csrf
                                <x-case name="numero_confirme" label="Numéro appelé et confirmé" :checked="$checks['numero_confirme'] ?? false" />
                                <x-case name="identite_verifiee" label="Identité et liens vérifiés" :checked="$checks['identite_verifiee'] ?? false" />
                                <x-case name="contact_demande" label="Second numéro ou e-mail demandé" hint="Facultatif, mais utile si le numéro change." :checked="$checks['contact_demande'] ?? false" />
                                <x-case name="frais_recu" label="Frais initial reçu ({{ fcfa($detail['frais']) }})" :checked="$checks['frais_recu'] ?? false" />
                                @if(isset($checks['le']))<p class="muted small">Dernière mise à jour le {{ dateheure_fr($checks['le']) }} par {{ $checks['par'] ?? '—' }}.</p>@endif
                                <button type="submit" class="btn btn--secondaire">Enregistrer les vérifications</button>
                            </form>
                            <a href="{{ route('gestion.adhesions.create', ['demande' => $demande->id]) }}" class="btn btn--plein">Valider et créer l’adhésion</a>
                            <p class="muted small">Ouvre la fiche d’adhésion pré-remplie ; le matricule est attribué à l’enregistrement.</p>
                        </section>
                        <section class="card">
                            <h2>Demander un complément</h2>
                            <form method="post" action="{{ route('gestion.demandes.completer', $demande) }}" class="form">
                                @csrf
                                <x-champ name="missing_note" label="Ce qui manque" required placeholder="ex. date de naissance de l’enfant 2" />
                                <x-liste name="prevenu" label="Prévenir le demandeur" :options="['telephone' => 'Par téléphone (appel du gestionnaire)', 'email' => 'Par e-mail (si renseigné)']" />
                                <button type="submit" class="btn btn--secondaire">Passer en « À compléter »</button>
                            </form>
                        </section>
                        <section class="card">
                            <h2>Refuser la demande</h2>
                            <form method="post" action="{{ route('gestion.demandes.refuser', $demande) }}" class="form" data-confirmer="Refuser la demande {{ $demande->reference }} ?">
                                @csrf
                                <x-liste name="refusal_reason" label="Motif" :options="$motifs" required />
                                <x-champ name="internal_comment" label="Commentaire" placeholder="Visible par les gestionnaires seulement" />
                                <button type="submit" class="btn btn--danger">Refuser</button>
                            </form>
                        </section>
                    @endcan
                @elseif($demande->adherent_id)
                    <a href="{{ route('gestion.adherents.show', $demande->adherent_id) }}" class="btn btn--secondaire">Voir la fiche de l’adhérent</a>
                @endif
            </div>
        @endif
    </div>
</x-layouts.gestion>
