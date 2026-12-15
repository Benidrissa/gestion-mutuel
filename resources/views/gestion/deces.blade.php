@php $peutSaisir = auth()->user()->peutSaisir(); $admin = auth()->user()->estAdmin(); @endphp
<x-layouts.gestion titre="Décès et appels">
    <div class="pagehead"><div><h1>Décès et appels de contribution</h1><p>Déclarez un décès, vérifiez le droit à l'appui, puis lancez l'appel à tous les adhérents.</p></div></div>
    <x-erreurs />

    <div class="grid2">
        @if($peutSaisir)
            <section class="card">
                <div class="section-titre"><span class="numero">1</span><h2>Déclarer un décès</h2></div>
                @if(! $adherent)
                    <form method="get" action="{{ route('gestion.deces.index') }}" class="form" role="search">
                        <x-champ name="q" label="Adhérent principal" :value="$q" placeholder="Nom, matricule ou téléphone" />
                        <button type="submit" class="btn btn--secondaire">Chercher</button>
                    </form>
                    @if($q !== '')
                        <div class="liste-liens">
                            @forelse($resultats as $r)
                                <a href="{{ route('gestion.deces.index', ['adherent' => $r->id]) }}"><span><span class="titre">{{ $r->nom_complet }}</span><span class="sous">{{ $r->matricule }} · {{ $r->status->libelle() }}</span></span><span class="fleche" aria-hidden="true">→</span></a>
                            @empty
                                <p class="vide">Aucun adhérent ne correspond.</p>
                            @endforelse
                        </div>
                    @endif
                @else
                    <p><strong>{{ $adherent->nom_complet }} — {{ $adherent->matricule }}</strong> · <a href="{{ route('gestion.deces.index') }}" class="small">changer</a></p>
                    <form method="get" action="{{ route('gestion.deces.index') }}" class="form">
                        <input type="hidden" name="adherent" value="{{ $adherent->id }}">
                        <div class="fields fields--2">
                            <x-liste name="personne" label="Personne décédée" :options="$personnes->mapWithKeys(fn ($p) => [$p->id => $p->nom_complet.' ('.mb_strtolower($p->lien).')'])->all()" :value="$personne?->id" vide="— Choisir —" required />
                            <x-champ name="date" type="date" label="Date du décès" required :value="$date->toDateString()" />
                        </div>
                        <button type="submit" class="btn btn--secondaire">Vérifier le droit à l'appui</button>
                    </form>
                    @if($evaluation)
                        <ul class="check-list" aria-label="Vérification automatique">
                            @foreach($evaluation['eligibilite']->conditions as $c)
                                <li><span class="{{ $c['ok'] ? 'ok' : 'ko' }}" aria-hidden="true">{{ $c['ok'] ? '✓' : '✗' }}</span><span>{{ $c['libelle'] }}</span></li>
                            @endforeach
                        </ul>
                        @if($evaluation['eligibilite']->eligible())
                            <p class="note note--ok">Appui dû : {{ fcfa($evaluation['montant']) }} (paramètre en vigueur à la date du décès), versé à {{ $evaluation['beneficiaire']['nom'] }}{{ $evaluation['beneficiaire']['type'] === 'ayant_droit' ? ', ayant droit de l’adhérent principal' : '' }}.</p>
                        @else
                            <p class="note note--warn">Une condition manque : l'appui sera « en attente de décision ». Seul l'administrateur principal pourra l'accorder, avec un motif.</p>
                        @endif
                        <form method="post" action="{{ route('gestion.deces.store') }}" enctype="multipart/form-data" class="form" data-confirmer="Enregistrer le décès de {{ $personne->nom_complet }} le {{ date_fr($date) }} ?">
                            @csrf
                            <input type="hidden" name="person_id" value="{{ $personne->id }}">
                            <input type="hidden" name="died_on" value="{{ $date->toDateString() }}">
                            <x-champ name="document" type="file" label="Justificatif" hint="Acte ou certificat de décès (PDF ou photo, 5 Mo au plus). Conservé hors du site public." accept=".pdf,.jpg,.jpeg,.png" />
                            <button type="submit" class="btn btn--plein">Enregistrer le décès</button>
                        </form>
                    @endif
                @endif
            </section>
        @endif

        <div class="col">
            @if($choisi && ! $choisi->call && $apercu && $peutSaisir)
                <section class="card" data-apercu-appel="montant-position" data-positions="{{ $apercu['positions'] }}" data-exemple="{{ $apercu['exemple_positions'] }}">
                    <div class="section-titre"><span class="numero">2</span><h2>Lancer l'appel de contribution</h2></div>
                    <p class="muted small">Décès de {{ $choisi->person->nom_complet }} ({{ $choisi->adherent->matricule }}) le {{ date_fr($choisi->died_on) }}.</p>
                    <form method="post" action="{{ route('gestion.appels.store') }}" class="form" data-confirmer="Lancer l'appel ? Une somme sera due par chaque adhérent concerné.">
                        @csrf
                        <input type="hidden" name="death_id" value="{{ $choisi->id }}">
                        @if($admin)
                            <x-champ name="amount_per_position" id="montant-position" label="Montant par position (F)" inputmode="numeric" :value="$apercu['montant']" hint="Proposé à la valeur du paramètre en vigueur ; l'administrateur principal peut le changer." />
                        @else
                            <input type="hidden" id="montant-position" value="{{ $apercu['montant'] }}">
                            <p>Montant par position : <strong>{{ fcfa($apercu['montant']) }}</strong> <span class="muted small">(fixé par l'administrateur principal)</span></p>
                        @endif
                        <dl class="infos">
                            <dt>Adhérents concernés</dt><dd>{{ nombre($apercu['adherents']) }} (actifs le jour du lancement)</dd>
                            <dt>Positions</dt><dd>{{ nombre($apercu['positions']) }}</dd>
                            <dt>Total attendu</dt><dd data-total>{{ fcfa($apercu['total']) }}</dd>
                            <dt>Exemple : adhérent à {{ $apercu['exemple_positions'] }} positions</dt><dd data-exemple-montant>{{ fcfa($apercu['exemple_positions'] * $apercu['montant']) }}</dd>
                            <dt>Date limite (lancement + {{ $apercu['delai'] }} jours)</dt><dd>{{ date_fr($apercu['date_limite']) }}</dd>
                        </dl>
                        <p class="note">Chaque adhérent recevra un message personnel avec sa part, son avance ou ses arriérés éventuels, et la date limite.</p>
                        <x-case name="email" label="Envoyer aussi par e-mail" hint="E-mails envoyés par lots depuis la messagerie de l’hébergement." :checked="true" />
                        <button type="submit" class="btn btn--plein">Lancer l’appel</button>
                    </form>
                </section>
            @endif

            @if($sansAppel->isNotEmpty() && $peutSaisir)
                <section class="card card--serre">
                    <h2>Décès sans appel lancé</h2>
                    <div class="liste-liens">
                        @foreach($sansAppel as $d)
                            <a href="{{ route('gestion.deces.index', ['deces' => $d->id]) }}"><span><span class="titre">{{ $d->person->nom_complet }}</span><span class="sous">{{ $d->adherent->matricule }} · décès le {{ date_fr($d->died_on) }} · {{ $d->decision->libelle() }}</span></span><span class="fleche" aria-hidden="true">→</span></a>
                        @endforeach
                    </div>
                </section>
            @endif

            @if($enAttente->isNotEmpty())
                <section class="card">
                    <h2>Appuis en attente de décision</h2>
                    @foreach($enAttente as $d)
                        <div class="bloc-personne">
                            <strong>{{ $d->person->nom_complet }} — {{ $d->adherent->matricule }} · décès le {{ date_fr($d->died_on) }}</strong>
                            <ul class="check-list">@foreach($d->eligibility as $c)<li><span class="{{ $c['ok'] ? 'ok' : 'ko' }}" aria-hidden="true">{{ $c['ok'] ? '✓' : '✗' }}</span><span>{{ $c['libelle'] }}</span></li>@endforeach</ul>
                            @if($admin)
                                <form method="post" action="{{ route('gestion.deces.decision', $d) }}" class="form">
                                    @csrf
                                    <x-champ name="reason" :id="'motif-'.$d->id" label="Motif de la décision" required />
                                    <div class="actions">
                                        <button type="submit" name="accorder" value="1" class="btn btn--petit">Accorder l’appui ({{ fcfa($d->support_amount) }})</button>
                                        <button type="submit" name="accorder" value="0" class="btn btn--danger btn--petit">Refuser</button>
                                    </div>
                                </form>
                            @else
                                <p class="muted small">Seul l'administrateur principal peut décider.</p>
                            @endif
                        </div>
                    @endforeach
                </section>
            @endif

            @if($aVerser->isNotEmpty() && $peutSaisir)
                <section class="card">
                    <h2>Appuis à verser</h2>
                    @foreach($aVerser as $d)
                        <form method="post" action="{{ route('gestion.deces.versement', $d) }}" class="form bloc-personne">
                            @csrf
                            <strong>{{ fcfa($d->support_amount) }} à {{ $d->beneficiary_name }}</strong>
                            <span class="muted small">Décès de {{ $d->person->nom_complet }} ({{ $d->adherent->matricule }}) le {{ date_fr($d->died_on) }} · {{ $d->decision->libelle() }}</span>
                            <div class="fields fields--2">
                                <x-champ name="paid_on" :id="'verse-'.$d->id" type="date" label="Date du versement" required :value="now()->toDateString()" />
                                <x-liste name="payment_method" :id="'mode-'.$d->id" label="Mode" :options="$modes" />
                            </div>
                            <button type="submit" class="btn btn--secondaire btn--petit">Enregistrer le versement</button>
                        </form>
                    @endforeach
                </section>
            @endif
        </div>
    </div>

    <section class="card">
        <h2>Historique des appels</h2>
        <div class="table-wrap">
            <table class="t">
                <thead><tr><th scope="col">Appel</th><th scope="col">Décès déclaré</th><th scope="col" class="r">Montant/position</th><th scope="col">Date limite</th><th scope="col" class="r">Collecté</th><th scope="col">Statut</th>@if($peutSaisir)<th scope="col">Action</th>@endif</tr></thead>
                <tbody>
                    @forelse($appels as $l)
                        @php $c = $l['appel']; @endphp
                        <tr>
                            <td>{{ $c->reference }}</td>
                            <td data-label="Décès déclaré">{{ $c->death->person->nom_complet }} ({{ mb_strtolower($c->death->person->lien) }})</td>
                            <td data-label="Montant/position" class="r">{{ fcfa($c->amount_per_position) }}</td>
                            <td data-label="Date limite">{{ date_fr($c->due_on) }}</td>
                            <td data-label="Collecté" class="r">{{ $l['stats']['taux'] }} % <span class="muted small">({{ fcfa($l['stats']['collecte']) }} sur {{ fcfa($l['stats']['attendu']) }})</span></td>
                            <td data-label="Statut"><x-statut :valeur="$c->status" /></td>
                            @if($peutSaisir)
                                <td data-label="Action">@if($c->status === \App\Enums\StatutAppel::EnCours)<form method="post" action="{{ route('gestion.appels.cloturer', $c) }}" data-confirmer="Clôturer l'appel {{ $c->reference }} ?">@csrf<button type="submit" class="linkbtn">Clôturer</button></form>@endif</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td class="vide-cell">Aucun appel lancé.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Décès enregistrés</h2>
        <div class="table-wrap">
            <table class="t">
                <thead><tr><th scope="col">Personne décédée</th><th scope="col">Adhérent</th><th scope="col">Date</th><th scope="col">Décision</th><th scope="col">Bénéficiaire</th><th scope="col">Versé le</th><th scope="col">Justificatif</th></tr></thead>
                <tbody>
                    @forelse($derniersDeces as $d)
                        <tr>
                            <td>{{ $d->person->nom_complet }}</td>
                            <td data-label="Adhérent"><a href="{{ route('gestion.adherents.show', $d->adherent) }}">{{ $d->adherent->matricule }}</a></td>
                            <td data-label="Date">{{ date_fr($d->died_on) }}</td>
                            <td data-label="Décision"><x-statut :valeur="$d->decision" />@if($d->decision_reason) <span class="muted small">{{ $d->decision_reason }}</span>@endif</td>
                            <td data-label="Bénéficiaire">{{ $d->beneficiary_name }} · {{ fcfa($d->support_amount) }}</td>
                            <td data-label="Versé le">{{ date_fr($d->paid_on) }}</td>
                            <td data-label="Justificatif">@if($d->document_path)<a href="{{ route('gestion.deces.justificatif', $d) }}">Voir</a>@else — @endif</td>
                        </tr>
                    @empty
                        <tr><td class="vide-cell">Aucun décès enregistré.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.gestion>
