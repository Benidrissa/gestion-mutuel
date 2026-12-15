@php
    $p = $prerempli;
    $v = fn ($cle, $defaut = null) => data_get($p, $cle, $defaut);
@endphp
<x-layouts.gestion titre="Nouvelle adhésion">
    <div class="pagehead">
        <div><h1>Nouvelle adhésion</h1><p>Fiche remplie par le gestionnaire avec l'adhérent principal, ou reprise d'une demande en ligne validée.</p></div>
        <a href="{{ $demande ? route('gestion.demandes.show', $demande) : route('gestion.adherents.index') }}" class="btn btn--secondaire">Annuler</a>
    </div>
    @if($demande)<p class="note">Reprise de la demande {{ $demande->reference }}. Vérifiez chaque information avec l’adhérent avant d’enregistrer.</p>@endif
    <x-erreurs />
    <form method="post" action="{{ route('gestion.adhesions.store') }}" class="grid2" novalidate>
        @csrf
        @if($demande)<input type="hidden" name="demande_id" value="{{ $demande->id }}">@endif
        <div class="col">
            <section class="card">
                <div class="section-titre"><span class="numero">1</span><h2>Adhérent principal</h2></div>
                <p class="muted small">L'adhérent principal se déclare en premier.</p>
                <div class="fields fields--2">
                    <x-champ name="adherent[last_name]" label="Nom" required :value="$v('adherent.last_name')" />
                    <x-champ name="adherent[first_names]" label="Prénoms" required :value="$v('adherent.first_names')" />
                    <x-champ name="adherent[birth_date]" type="date" label="Date de naissance" required :value="$v('adherent.birth_date')" />
                    <x-liste name="adherent[sex]" label="Sexe" :options="['F' => 'F', 'M' => 'M']" vide="— Choisir —" required :value="$v('adherent.sex')" />
                    <x-champ name="adherent[phone]" type="tel" label="Téléphone principal" required inputmode="tel" placeholder="07 00 00 00 00" hint="Obligatoire. Pour joindre l'adhérent ; aucun SMS n'est envoyé." :value="$v('adherent.phone')" />
                    <x-champ name="adherent[second_phone]" type="tel" label="Second numéro (facultatif)" inputmode="tel" placeholder="05 00 00 00 00" hint="Autre numéro ou celui d'un proche, utile si le premier change." :value="$v('adherent.second_phone')" />
                    <x-champ name="adherent[second_phone_owner]" label="Second numéro : à qui est-il ? (facultatif)" placeholder="ex. Personne fictive B (frère)" />
                    <x-champ name="adherent[email]" type="email" label="E-mail (facultatif)" placeholder="nom@exemple.com" hint="Notifications et lien du code PIN. Sans e-mail : code provisoire remis par le gestionnaire." :value="$v('adherent.email')" />
                    <x-champ name="adherent[neighbourhood]" label="Adresse ou quartier" required :value="$v('adherent.neighbourhood')" />
                    <x-champ name="adherent[joined_on]" type="date" label="Date d'adhésion" required :value="now()->toDateString()" />
                    @can('operations.saisir')
                        <x-champ name="adherent[matricule]" label="Matricule existant (reprise des registres, facultatif)" placeholder="MCSD-0042" hint="Laisser vide : le matricule est attribué automatiquement." />
                    @endcan
                </div>
            </section>
            <section class="card">
                <div class="section-titre"><span class="numero">2</span><h2>Famille nucléaire</h2></div>
                <p class="muted small">Conjoint(e) et enfants : {{ fcfa($forfait) }} pour l'ensemble, quel que soit leur nombre.</p>
                <x-case name="famille_cochee" label="Déclarer la famille nucléaire" :checked="$v('famille_cochee', false)" data-famille />
                @include('partials.lignes-famille', ['valeurs' => old('famille', $v('famille', []))])
            </section>
            <section class="card">
                <div class="section-titre"><span class="numero">3</span><h2>Autres personnes rattachées</h2></div>
                <p class="muted small">Personnes au choix de l'adhérent hors famille nucléaire : {{ fcfa($frais) }} par personne.</p>
                @include('partials.lignes-autres', ['valeurs' => array_values(array_filter(old('autres', $v('autres', [])), fn ($x) => filled($x['name'] ?? null)))])
            </section>
            <section class="card">
                <div class="section-titre"><span class="numero">4</span><h2>Ayant droit</h2></div>
                <p class="muted small">Personne qui recevra l'appui de la mutuelle si l'adhérent principal décède.</p>
                <div class="fields fields--2">
                    <x-champ name="beneficiary[name]" label="Nom et prénom" required :value="$v('beneficiary.name')" />
                    <x-champ name="beneficiary[relation]" label="Lien avec l'adhérent" required placeholder="ex. frère, sœur, enfant" :value="$v('beneficiary.relation')" />
                    <x-champ name="beneficiary[phone]" type="tel" label="Téléphone" inputmode="tel" :value="$v('beneficiary.phone') ? tel($v('beneficiary.phone')) : null" />
                </div>
            </section>
        </div>
        <div class="col col--etroite">
            <section class="card">
                <div class="section-titre"><span class="numero">5</span><h2>Frais initial et carence</h2></div>
                <p class="muted small">Calcul automatique à partir des paramètres en vigueur.</p>
                @include('partials.estimation', ['frais' => $frais, 'forfait' => $forfait, 'inclus' => $inclus, 'familleCochee' => $v('famille_cochee', false), 'famille' => $v('famille', []), 'autres' => $v('autres', [])])
                <div class="fields">
                    <x-champ name="paiement[amount]" label="Montant reçu (F)" inputmode="numeric" placeholder="0" hint="Laisser vide si rien n'est payé aujourd'hui." />
                    <x-liste name="paiement[method]" label="Mode de paiement" :options="collect(\App\Enums\ModePaiement::cases())->mapWithKeys(fn ($m) => [$m->value => $m->libelle()])->all()" />
                </div>
                <p class="note">Si le frais initial est payé en totalité aujourd'hui, la carence de {{ $carence }} mois commence le {{ date_fr(now()) }} et se termine le {{ date_fr($finCarence) }}. L'adhérent sera actif à cette date.</p>
            </section>
            <section class="card">
                <div class="section-titre"><span class="numero">6</span><h2>Accès à l'espace membre</h2></div>
                <p class="note">Identifiant de connexion : le matricule attribué à l'enregistrement. Il ne dépend ni du téléphone ni de l'e-mail.</p>
                <x-case name="acces[activation]" label="Envoyer l'e-mail d'activation (si une adresse est saisie)" hint="L'adhérent choisit lui-même son code PIN ; le gestionnaire ne le connaît jamais." :checked="true" />
                <x-case name="acces[provisoire]" label="Pas d'e-mail : code PIN provisoire à remettre" hint="Après l'enregistrement, générez-le depuis la fiche (Accès en ligne) et remettez-le en main propre ; valable 48 heures, à changer à la première connexion." />
                <button type="submit" class="btn btn--plein">Enregistrer l’adhésion</button>
            </section>
        </div>
    </form>
</x-layouts.gestion>
