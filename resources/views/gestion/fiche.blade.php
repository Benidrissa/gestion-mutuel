@php $peutSaisir = auth()->user()->can('fiche.saisir'); $operations = auth()->user()->can('operations.saisir'); $user = $adherent->user; @endphp
<x-layouts.gestion :titre="$adherent->nom_complet">
    <a href="{{ route('gestion.adherents.index') }}" class="retour">← Retour à la liste</a>
    <div class="pagehead">
        <div>
            <h1>{{ $adherent->nom_complet }}</h1>
            <p>Matricule {{ $adherent->matricule }} · adhérent depuis le {{ date_fr($adherent->joined_on) }} · {{ pluriel($positions, 'position') }}</p>
        </div>
        @if($peutSaisir)
            <div class="actions">
                @if($operations)<a href="{{ route('gestion.paiements.index', ['adherent' => $adherent->id]) }}" class="btn">Enregistrer un paiement</a>@endif
                @if($operations)<a href="{{ route('gestion.communications.index', ['adherent' => $adherent->id]) }}" class="btn btn--secondaire">Envoyer un message</a>@endif
                <a href="{{ route('gestion.adherents.edit', $adherent) }}" class="btn btn--secondaire">Modifier la fiche</a>
            </div>
        @endif
    </div>

    @if(session('code_provisoire'))
        <div class="note note--warn" role="alert">
            <strong>Code PIN provisoire : <span class="cle">{{ session('code_provisoire') }}</span></strong>
            <p>Remettez-le en main propre à l'adhérent (identifiant : {{ $adherent->matricule }}). Il est valable 48 heures et ne sera plus affiché.</p>
        </div>
    @endif
    <x-erreurs />

    <div class="stats">
        <section class="stat">
            <span class="lib">Statut</span><span><x-statut :valeur="$adherent->status" /></span>
            <span class="det">
                @switch($adherent->status)
                    @case(\App\Enums\StatutAdherent::Actif) Carence terminée le {{ date_fr($adherent->waiting_ends_on) }} @break
                    @case(\App\Enums\StatutAdherent::EnCarence) Fin de carence le {{ date_fr($adherent->waiting_ends_on) }} @break
                    @case(\App\Enums\StatutAdherent::FraisInitialDu) Frais initial restant : {{ fcfa($situation->fraisInitialDu) }} @break
                    @default Depuis le {{ date_fr($adherent->status_since) }}
                @endswitch
            </span>
        </section>
        <x-stat lib="Solde" :val="fcfa($situation->solde)" :negatif="$situation->solde < 0" :det="$situation->solde < 0 ? 'Reste à payer' : ($situation->solde > 0 ? 'Avance' : 'À jour')" />
        <x-stat lib="Arriérés" :val="fcfa($situation->arrieres)" :negatif="$situation->arrieres > 0" det="Appels dont la date limite est passée" />
        <x-stat lib="Avance" :val="fcfa($situation->avance)" det="Déduite du prochain appel" />
    </div>

    <div class="grid2">
        <div class="col">
            <section class="card">
                <h2>Personnes déclarées</h2>
                <div class="table-wrap">
                    <table class="t">
                        <thead><tr><th scope="col">Nom et prénom</th><th scope="col">Lien</th><th scope="col">Déclaré le</th><th scope="col">Fin de carence</th><th scope="col">Statut</th>@if($operations)<th scope="col">Action</th>@endif</tr></thead>
                        <tbody>
                            @foreach($adherent->persons as $p)
                                <tr>
                                    <td>{{ $p->nom_complet }}</td>
                                    <td data-label="Lien">{{ $p->lien }}</td>
                                    <td data-label="Déclaré le">{{ date_fr($p->declared_on) }}</td>
                                    <td data-label="Fin de carence">{{ date_fr($p->waiting_ends_on) }}</td>
                                    <td data-label="Statut"><x-statut :valeur="$p->status" />@if($p->status_on) <span class="muted small">le {{ date_fr($p->status_on) }}</span>@endif</td>
                                    @if($operations)
                                        <td data-label="Action">
                                            @if($p->status === \App\Enums\StatutPersonne::Active && Route::has('gestion.deces.index'))
                                                <a href="{{ route('gestion.deces.index', ['personne' => $p->id]) }}">Déclarer un décès</a>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($peutSaisir && ! in_array($adherent->status, [\App\Enums\StatutAdherent::Decede, \App\Enums\StatutAdherent::Parti], true))
                    <details class="depliant">
                        <summary>+ Ajouter une personne</summary>
                        <form method="post" action="{{ route('gestion.adherents.personnes.store', $adherent) }}" class="form">
                            @csrf
                            <p class="muted small">Une autre personne paie le frais par personne ; un conjoint ou un enfant ajouté à une famille nucléaire déjà déclarée ne paie rien. Chaque personne ajoutée a sa propre carence.</p>
                            <div class="fields fields--2">
                                <x-champ name="name" label="Nom et prénom" required />
                                <x-liste name="relation" label="Lien" :options="['conjoint' => 'Conjoint(e)', 'enfant' => 'Enfant', 'autre' => 'Autre personne']" />
                                <x-champ name="relation_detail" label="Lien précis (autre personne)" placeholder="ex. mère, frère" />
                                <x-champ name="birth_date" type="date" label="Date de naissance" />
                                <x-liste name="sex" label="Sexe" :options="['F' => 'F', 'M' => 'M']" vide="—" />
                                <x-champ name="declared_on" type="date" label="Date de déclaration" required :value="now()->toDateString()" />
                            </div>
                            <button type="submit" class="btn">Déclarer la personne</button>
                        </form>
                    </details>
                    <details class="depliant">
                        <summary>Retirer une personne (hors décès)</summary>
                        @foreach($adherent->persons->where('status', \App\Enums\StatutPersonne::Active)->where('relation', '!=', \App\Enums\Relation::Principal) as $p)
                            <form method="post" action="{{ route('gestion.adherents.personnes.retirer', [$adherent, $p]) }}" class="form bloc-personne" data-confirmer="Retirer {{ $p->nom_complet }} ? Elle ne comptera plus pour les appels suivants.">
                                @csrf
                                <strong>{{ $p->nom_complet }}</strong>
                                <div class="fields fields--2">
                                    <x-champ name="reason" :id="'motif-'.$p->id" label="Motif" required />
                                    <x-champ name="status_on" :id="'date-'.$p->id" type="date" label="Date du retrait" required :value="now()->toDateString()" />
                                </div>
                                <button type="submit" class="btn btn--danger btn--petit">Retirer</button>
                            </form>
                        @endforeach
                    </details>
                @endif
            </section>

            <section class="card">
                <h2>Mouvements du compte</h2>
                <div class="table-wrap">
                    <table class="t">
                        <thead><tr><th scope="col">Opération</th><th scope="col">Date</th><th scope="col" class="r">Montant</th><th scope="col" class="r">Solde</th></tr></thead>
                        <tbody>
                            @forelse($releve as $ligne)
                                @php $e = $ligne['entree']; $annule = $e->payment?->estAnnule() && $e->type === \App\Enums\TypeMouvement::Paiement; @endphp
                                <tr class="{{ $annule ? 'annule' : '' }}">
                                    <td>{{ $e->label }}@if($annule) <x-badge type="neutre">Annulé</x-badge><span class="muted small"> {{ $e->payment->cancel_reason }}</span>@endif</td>
                                    <td data-label="Date">{{ date_fr($e->entry_date) }}</td>
                                    <td data-label="Montant" class="r montant {{ $e->debit > 0 ? 'negatif' : '' }}">{{ fcfa($e->credit - $e->debit) }}</td>
                                    <td data-label="Solde" class="r {{ $ligne['solde'] < 0 ? 'negatif' : '' }}">{{ fcfa($ligne['solde']) }}</td>
                                </tr>
                            @empty
                                <tr><td class="vide-cell">Aucun mouvement.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            @if($appels->isNotEmpty())
                <section class="card">
                    <h2>Appels de contribution</h2>
                    <div class="table-wrap">
                        <table class="t">
                            <thead><tr><th scope="col">Appel</th><th scope="col">Date limite</th><th scope="col" class="r">Dû</th><th scope="col" class="r">Payé</th><th scope="col" class="r">Reste</th><th scope="col">Statut</th></tr></thead>
                            <tbody>
                                @foreach($appels as $l)
                                    <tr><td>{{ $l['appel']->reference }}</td><td data-label="Date limite">{{ date_fr($l['appel']->due_on) }}</td><td data-label="Dû" class="r">{{ fcfa($l['du']) }}</td><td data-label="Payé" class="r">{{ fcfa($l['paye']) }}</td><td data-label="Reste" class="r">{{ fcfa($l['reste']) }}</td><td data-label="Statut"><x-badge :type="$l['badge']">{{ $l['statut'] }}</x-badge></td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        <div class="col col--etroite">
            @if($peutSaisir && $adherent->status !== \App\Enums\StatutAdherent::Decede)
                <section class="card">
                    <h2>Changer le statut</h2>
                    <form method="post" action="{{ route('gestion.adherents.statut', $adherent) }}" class="form" data-confirmer="Appliquer ce changement de statut ?">
                        @csrf
                        <x-liste name="status" label="Nouveau statut" :options="$statuts" required />
                        <x-champ name="effective_on" type="date" label="Date d'effet" required :value="now()->toDateString()" />
                        <x-champ name="reason" label="Motif ou commentaire" required placeholder="ex. démission par courrier du …" />
                        <p class="note">Si l'adhérent principal décède, l'appui revient à son ayant droit : {{ $adherent->currentBeneficiary?->name ?? 'aucun enregistré' }}@if($adherent->currentBeneficiary) ({{ $adherent->currentBeneficiary->relation }})@endif. @if($operations) Pour un décès, préférez « Déclarer un décès » : il vérifie le droit à l'appui. @else Un décès se déclare par le gestionnaire, dans « Décès et appels » : il vérifie le droit à l'appui. @endif</p>
                        <button type="submit" class="btn">Appliquer le statut</button>
                    </form>
                </section>
            @endif

            <section class="card">
                <div><h2>Téléphones</h2><p class="muted small">Mis à jour par le gestionnaire. L'identifiant de connexion ne change pas.</p></div>
                <dl class="infos">
                    <dt>Principal</dt><dd>{{ tel($adherent->telephonePrincipal()?->number) }}<br><span class="muted small">@if($adherent->telephonePrincipal()?->confirmed_on) confirmé le {{ date_fr($adherent->telephonePrincipal()->confirmed_on) }} @else jamais confirmé @endif</span></dd>
                    <dt>Second numéro</dt><dd>{{ tel($adherent->secondTelephone()?->number) }}@if($adherent->secondTelephone()?->owner_label)<br><span class="muted small">{{ $adherent->secondTelephone()->owner_label }}</span>@endif</dd>
                </dl>
                @if($peutSaisir)
                    <div class="actions">
                        @if($adherent->telephonePrincipal())
                            <form method="post" action="{{ route('gestion.adherents.telephone.confirmer', [$adherent, $adherent->telephonePrincipal()]) }}">@csrf<button type="submit" class="btn btn--secondaire btn--petit">Marquer comme confirmé</button></form>
                        @endif
                    </div>
                    <details class="depliant">
                        <summary>Mettre à jour un numéro</summary>
                        <form method="post" action="{{ route('gestion.adherents.telephone', $adherent) }}" class="form">
                            @csrf
                            <x-liste name="kind" label="Numéro" :options="['principal' => 'Téléphone principal', 'second' => 'Second numéro']" />
                            <x-champ name="number" type="tel" label="Nouveau numéro" inputmode="tel" placeholder="07 00 00 00 00" hint="Second numéro : laisser vide pour le retirer." />
                            <x-champ name="owner_label" label="Second numéro : à qui est-il ?" placeholder="ex. Personne fictive B (frère)" />
                            <button type="submit" class="btn">Enregistrer le numéro</button>
                        </form>
                    </details>
                @endif
                <div class="table-wrap">
                    <table class="t t--petite">
                        <thead><tr><th scope="col">Numéro</th><th scope="col">Type</th><th scope="col">Depuis</th><th scope="col">Remplacé le</th><th scope="col">Saisi par</th></tr></thead>
                        <tbody>
                            @foreach($telephones as $t)
                                <tr><td>{{ tel($t->number) }}</td><td data-label="Type">{{ $t->kind === 'principal' ? 'Principal' : 'Second' }}</td><td data-label="Depuis">{{ date_fr($t->created_at) }}</td><td data-label="Remplacé le">{{ $t->is_current ? 'actuel' : date_fr($t->replaced_on) }}</td><td data-label="Saisi par">{{ $t->auteur?->name ?? '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="card">
                <h2>Ayant droit</h2>
                <p>{{ $adherent->currentBeneficiary?->name ?? 'Aucun ayant droit enregistré' }}@if($adherent->currentBeneficiary) · {{ $adherent->currentBeneficiary->relation }} · {{ tel($adherent->currentBeneficiary->phone) }}@endif</p>
                @if($peutSaisir)
                    <details class="depliant">
                        <summary>Changer l’ayant droit</summary>
                        <form method="post" action="{{ route('gestion.adherents.ayant-droit', $adherent) }}" class="form">
                            @csrf
                            <x-champ name="name" id="ad-nom" label="Nom et prénom" required />
                            <x-champ name="relation" id="ad-lien" label="Lien avec l'adhérent" required />
                            <x-champ name="phone" id="ad-tel" type="tel" label="Téléphone" inputmode="tel" />
                            <x-champ name="valid_from" type="date" label="À partir du" required :value="now()->toDateString()" />
                            <button type="submit" class="btn">Enregistrer</button>
                        </form>
                    </details>
                @endif
                @if($ayantsDroit->count() > 1)
                    <ul class="check-list muted">
                        @foreach($ayantsDroit->skip(1) as $b)<li>{{ $b->name }} ({{ $b->relation }}) : du {{ date_fr($b->valid_from) }} au {{ date_fr($b->valid_to) }}</li>@endforeach
                    </ul>
                @endif
            </section>

            <section class="card">
                <h2>Accès en ligne</h2>
                <p class="muted">
                    Identifiant : {{ $user?->login }}.
                    @if($user?->activated_at) Compte activé le {{ date_fr($user->activated_at) }}. @else Compte pas encore activé. @endif
                    @if($user?->last_login_at) Dernière connexion le {{ date_fr($user->last_login_at) }}. @endif
                    Le code PIN est choisi par l'adhérent.
                </p>
                @if($user?->estBloque())<p class="note note--alert">Accès bloqué{{ $user->blocked_by_admin ? " : seul l'administrateur peut le débloquer" : ' jusqu’à '.$user->locked_until->format('H:i') }}.</p>@endif
                @if($user?->provisional_requested_at)<p class="note note--warn">Code provisoire demandé le {{ date_fr($user->provisional_requested_at) }} : à générer ci-dessous et à remettre en main propre.</p>@endif
                <div class="actions">
                    @if($peutSaisir && $adherent->email)
                        <form method="post" action="{{ route('gestion.adherents.acces.activation', $adherent) }}">@csrf<button type="submit" class="btn btn--secondaire btn--petit">{{ $user?->activated_at ? 'Envoyer un lien de code PIN' : 'Renvoyer l’e-mail d’activation' }}</button></form>
                    @endif
                    @can('fiche.saisir')
                        @if($user?->estBloque())
                            <form method="post" action="{{ route('gestion.adherents.acces.debloquer', $adherent) }}">@csrf<button type="submit" class="btn btn--secondaire btn--petit">Débloquer l’accès</button></form>
                        @endif
                    @endcan
                </div>
                @can('fiche.saisir')
                    <section class="card card--doux card--serre">
                        <strong>Réinitialiser le code PIN</strong>
                        <p class="muted small">Gestionnaire ou administrateur, après vérification de l’identité (en personne, ou par rappel à un numéro de la fiche, avec la date de naissance et le nom de l’ayant droit), génère un code provisoire valable 48 heures, envoyé par e-mail ou remis en main propre ; l’adhérent le change à sa connexion suivante.</p>
                        <form method="post" action="{{ route('gestion.adherents.acces.provisoire', $adherent) }}" class="form" data-confirmer="Générer un code PIN provisoire ? L'ancien code ne marchera plus.">
                            @csrf
                            <x-case name="identite_verifiee" label="J'ai vérifié l'identité de l'adhérent" />
                            @if($adherent->email)<x-case name="par_email" label="Envoyer aussi le code par e-mail ({{ $adherent->email }})" />@endif
                            <button type="submit" class="btn btn--secondaire btn--petit">Réinitialiser le code PIN</button>
                        </form>
                    </section>
                @endcan
            </section>

            <section class="card">
                <h2>Historique des statuts</h2>
                <ul class="check-list">
                    @foreach($adherent->statusHistory as $h)
                        <li><span><strong>{{ date_fr($h->effective_on) }}</strong> · {{ $h->new_status->libelle() }}@if($h->reason) — {{ $h->reason }}@endif <span class="muted small">({{ $h->auteur?->name ?? 'automatique' }})</span></span></li>
                    @endforeach
                </ul>
            </section>
        </div>
    </div>
</x-layouts.gestion>
