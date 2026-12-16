<x-layouts.gestion titre="Paramètres">
    <div class="pagehead"><div><h1>Paramètres</h1><p>Réservés à l'administrateur principal. Chaque changement a une date d'effet et reste dans l'historique.</p></div></div>
    <p class="note">Un nouveau montant ne s'applique qu'aux adhésions et aux appels créés à partir de sa date d'effet. Les montants déjà dus ne changent pas.</p>
    @if(session('code_compte'))
        <div class="note note--warn" role="alert">
            <strong>Code PIN provisoire de {{ session('code_compte')['nom'] }} (identifiant {{ session('code_compte')['login'] }}) : <span class="cle">{{ session('code_compte')['code'] }}</span></strong>
            <p>Remettez-le en main propre. Valable 48 heures, à changer à la première connexion ; la double vérification sera ensuite demandée. Il ne sera plus affiché.</p>
        </div>
    @endif
    <x-erreurs />

    @foreach($groupes as $cle => $groupe)
        <section class="card">
            <h2>{{ $groupe['titre'] }}</h2>
            <div class="table-wrap">
                <table class="t">
                    <thead><tr><th scope="col">Paramètre</th><th scope="col">Valeur actuelle</th><th scope="col">En vigueur depuis</th><th scope="col">Modifier</th></tr></thead>
                    <tbody>
                        @foreach($groupe['parametres'] as $l)
                            @php $p = $l['parametre']; @endphp
                            <tr>
                                <td>{{ $p->libelle() }}@if($l['prochaine'])<br><x-badge type="info">{{ $p->formater($p->convertir($l['prochaine']->value)) }} à partir du {{ date_fr($l['prochaine']->effective_from) }}</x-badge>@endif</td>
                                <td data-label="Valeur actuelle" class="strong">{{ $p->formater($l['valeur']) }}</td>
                                <td data-label="En vigueur depuis">{{ $l['ligne'] && $l['ligne']->effective_from->year > 2000 ? date_fr($l['ligne']->effective_from) : 'l’origine' }}</td>
                                <td data-label="Modifier">
                                    <details class="depliant">
                                        <summary>Modifier</summary>
                                        <form method="post" action="{{ route('gestion.parametres.modifier') }}" class="form" data-confirmer="Enregistrer cette nouvelle valeur ?">
                                            @csrf
                                            <input type="hidden" name="key" value="{{ $p->value }}">
                                            @if($p->type() === 'booleen')
                                                <x-liste name="value" :id="'v-'.$p->value" label="Nouvelle valeur" :options="['1' => 'Oui', '0' => 'Non']" :value="$l['valeur'] ? '1' : '0'" />
                                            @else
                                                <x-champ name="value" :id="'v-'.$p->value" label="Nouvelle valeur ({{ $p->type() === 'montant' ? 'F' : $p->type() }})" inputmode="numeric" :value="(string) (int) $l['valeur']" />
                                            @endif
                                            <x-champ name="effective_from" :id="'d-'.$p->value" type="date" label="Date d'effet" :value="now()->toDateString()" />
                                            <button type="submit" class="btn btn--petit">Enregistrer</button>
                                        </form>
                                        @if($l['historique']->count() > 1)
                                            <ul class="check-list muted small">@foreach($l['historique'] as $h)<li>{{ $p->formater($p->convertir($h->value)) }} à partir du {{ $h->effective_from->year > 2000 ? date_fr($h->effective_from) : 'l’origine' }}</li>@endforeach</ul>
                                        @endif
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($cle === 'securite')
                <p class="muted small">Codes refusés : chiffres identiques, suites (0000, 1234, 4321…), date de naissance, ancien code. Double vérification (TOTP) obligatoire pour l’administrateur, les gestionnaires et la consultation. Aucun SMS ni service payant.</p>
            @endif
        </section>
    @endforeach

    <section class="card">
        <div><h2>Comptes de gestion et rôles</h2><p class="muted small">Qui peut faire quoi. L’administrateur ne peut pas réinitialiser sa propre double vérification (commande serveur mcsd:reset-2fa).</p></div>
        <div class="table-wrap">
            <table class="t">
                <thead><tr><th scope="col">Nom</th><th scope="col">Rôle</th><th scope="col">Peut</th><th scope="col">Double vérification</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                    @foreach($comptes as $c)
                        <tr>
                            <td>{{ $c->name }}<br><span class="muted small">{{ $c->login }}@if(! $c->is_active) · désactivé @endif @if($c->estBloque()) · bloqué @endif</span></td>
                            <td data-label="Rôle">{{ $c->role->libelle() }}</td>
                            <td data-label="Peut">{{ $c->role->peut() }}</td>
                            <td data-label="Double vérification">@if($c->totpActive())<x-badge type="ok">Activée</x-badge>@else<x-badge type="warn">À activer</x-badge>@endif</td>
                            <td data-label="Actions">
                                @if($c->id !== auth()->id())
                                    <div class="actions">
                                        <form method="post" action="{{ route('gestion.parametres.comptes.pin', $c) }}" data-confirmer="Générer un code PIN provisoire pour {{ $c->name }} ?">@csrf<button type="submit" class="linkbtn">Code PIN</button></form>
                                        @if($c->totpActive())<form method="post" action="{{ route('gestion.parametres.comptes.totp', $c) }}" data-confirmer="Réinitialiser la double vérification de {{ $c->name }} ?">@csrf<button type="submit" class="linkbtn">Double vérification</button></form>@endif
                                        @if($c->estBloque())<form method="post" action="{{ route('gestion.parametres.comptes.debloquer', $c) }}">@csrf<button type="submit" class="linkbtn">Débloquer</button></form>@endif
                                        <form method="post" action="{{ route('gestion.parametres.comptes.actif', $c) }}" data-confirmer="{{ $c->is_active ? 'Désactiver' : 'Réactiver' }} le compte de {{ $c->name }} ?">@csrf<button type="submit" class="linkbtn">{{ $c->is_active ? 'Désactiver' : 'Réactiver' }}</button></form>
                                    </div>
                                @else
                                    <span class="muted small">Votre compte</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <details class="depliant">
            <summary>+ Ajouter un compte de gestion</summary>
            <form method="post" action="{{ route('gestion.parametres.comptes.store') }}" class="form">
                @csrf
                <div class="fields fields--2">
                    <x-champ name="name" id="compte-nom" label="Nom affiché" required />
                    <x-champ name="login" id="compte-login" label="Identifiant de connexion" required hint="Lettres, chiffres et tirets." />
                    <x-champ name="email" id="compte-email" type="email" label="E-mail (pour le lien « code PIN oublié »)" />
                    <x-liste name="role" id="compte-role" label="Rôle" :options="$roles" value="gestionnaire" />
                </div>
                <button type="submit" class="btn">Créer le compte</button>
                <p class="muted small">Un code PIN provisoire est généré et affiché une seule fois ; la double vérification est demandée à la première connexion.</p>
            </form>
        </details>
    </section>

    <section class="card">
        <div><h2>Contenu du site public</h2><p class="muted small">Les chiffres clés se calculent seuls, sauf si vous choisissez d’en saisir la valeur ; les textes se saisissent ici. Pour l’histoire : une ligne par étape « Année | Titre | Texte » ; pour les objectifs : « Titre | Texte ». Champs possibles : {appui}, {frais_par_personne}, {forfait_famille}, {carence}, {delai}.</p></div>
        @php
            $saisis = count(array_filter($chiffres, fn ($c) => $c['saisie'] !== null));
            $erreursChiffres = collect(array_keys($chiffres))->contains(fn ($cle) => $errors->has('valeur_'.$cle) || $errors->has('mode_'.$cle));
        @endphp
        <details class="depliant" @if($erreursChiffres) open @endif>
            <summary><span>Chiffres clés « Nos actions en chiffres » <span class="muted small">— {{ $saisis === 0 ? 'calcul automatique' : pluriel($saisis, 'valeur saisie', 'valeurs saisies') }}</span></span></summary>
            <form method="post" action="{{ route('gestion.parametres.chiffres') }}" class="form">
                @csrf
                <p class="muted small">Pour chaque chiffre, gardez le calcul automatique à partir de la base de données, ou choisissez « Valeur saisie » et indiquez le nombre à afficher (par exemple pour compter les années d’avant le site). Vous pouvez revenir au calcul automatique à tout moment.</p>
                @foreach($chiffres as $cle => $c)
                    <fieldset class="chiffre-cle">
                        <legend>{{ $c['libelle'] }}</legend>
                        <div class="fields fields--2">
                            <x-liste :name="'mode_'.$cle" :id="'mode-'.$cle" label="Valeur affichée" :options="['auto' => 'Calcul automatique : '.\App\Services\ChiffresCles::formater($cle, $c['calcule']), 'saisie' => 'Valeur saisie']" :value="$c['saisie'] === null ? 'auto' : 'saisie'" />
                            <x-champ :name="'valeur_'.$cle" :id="'valeur-'.$cle" :label="$cle === 'montant_decaisse' ? 'Montant à afficher (F)' : 'Nombre à afficher'" inputmode="numeric" :value="$c['saisie'] === null ? '' : (string) $c['saisie']" />
                        </div>
                    </fieldset>
                @endforeach
                <button type="submit" class="btn btn--petit">Enregistrer les chiffres clés</button>
            </form>
        </details>
        @foreach($textes as $t)
            <details class="depliant">
                <summary>{{ $t->title }} <span class="muted small">— modifié le {{ date_fr($t->updated_at) }}</span></summary>
                <form method="post" action="{{ route('gestion.parametres.textes', $t) }}" class="form">
                    @csrf
                    <x-champ name="body" :id="'texte-'.$t->id" type="textarea" :label="$t->title" :value="$t->body" />
                    <button type="submit" class="btn btn--petit">Enregistrer</button>
                </form>
            </details>
        @endforeach
        <details class="depliant">
            <summary>Membres du bureau ({{ $bureau->count() }})</summary>
            <p class="muted small">Section affichée sur le site public seulement si le paramètre « Afficher les membres du bureau » est à « Oui ».</p>
            <ul class="check-list">
                @foreach($bureau as $m)
                    <li><span>{{ $m->name }} — {{ $m->role_title }} @if(! $m->is_visible)<x-badge type="neutre">masqué</x-badge>@endif</span>
                        <form method="post" action="{{ route('gestion.parametres.bureau.basculer', $m) }}">@csrf<button type="submit" class="linkbtn">{{ $m->is_visible ? 'Masquer' : 'Afficher' }}</button></form></li>
                @endforeach
            </ul>
            <form method="post" action="{{ route('gestion.parametres.bureau.store') }}" class="form">
                @csrf
                <div class="fields fields--2">
                    <x-champ name="name" id="bureau-nom" label="Nom" required />
                    <x-champ name="role_title" id="bureau-role" label="Fonction" required />
                </div>
                <button type="submit" class="btn btn--secondaire btn--petit">Ajouter</button>
            </form>
        </details>
    </section>

    @if($sauvegardes->isNotEmpty() || Route::has('gestion.sauvegardes.telecharger'))
        @include('gestion.partials.sauvegardes')
    @endif
</x-layouts.gestion>
