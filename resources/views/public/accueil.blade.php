<x-layouts.public titre="Accueil">
    <section class="hero">
        <div class="container hero-in">
            <div class="hero-text">
                <div class="hero-marque">
                    <img src="{{ asset_v('img/logo.png') }}" width="96" height="106" alt="">
                    <span class="surtitre">Mutuelle de solidarité</span>
                </div>
                <h1>{{ config('mcsd.nom') }}</h1>
                <p class="slogan">{{ config('mcsd.slogan') }}</p>
                <p class="lead">{{ $accroche }}</p>
                <div class="actions">
                    <a href="{{ route('adhesion.create') }}" class="btn">Demander mon adhésion</a>
                    <a href="{{ Route::has('connexion') ? route('connexion') : '#' }}" class="btn btn--secondaire">Accéder à mon espace</a>
                </div>
            </div>
            <div class="hero-side">
                <section class="card">
                    <h2>Comment fonctionne la mutuelle</h2>
                    <div class="section-titre"><span class="numero">1</span><h3>Adhésion</h3></div>
                    <p class="muted">L'adhérent principal remplit la demande en ligne ou auprès d'un gestionnaire : il se déclare, puis les personnes de son choix et un ayant droit. Le gestionnaire valide l'adhésion. Frais initial : {{ fcfa($frais) }} par personne, {{ fcfa($forfait) }} pour toute la famille nucléaire.</p>
                    <div class="section-titre"><span class="numero">2</span><h3>Carence</h3></div>
                    <p class="muted">Une fois le frais initial payé en totalité, une période de carence de {{ $carence }} mois s'applique. Ensuite, l'adhérent devient membre actif.</p>
                    <div class="section-titre"><span class="numero">3</span><h3>Solidarité</h3></div>
                    <p class="muted">En cas de décès d'une personne déclarée, la mutuelle verse un appui de {{ fcfa($appui) }}. Chaque adhérent contribue selon le nombre de personnes qu'il a déclarées.</p>
                </section>
            </div>
        </div>
    </section>

    <section class="pubsection" aria-labelledby="chiffres">
        <div class="container">
            <h2 id="chiffres">Nos actions en chiffres</h2>
            <p class="muted small">{{ $chiffres['saisis'] === [] ? 'Calculés automatiquement à partir de la base de données.' : 'Tenus à jour par la mutuelle.' }}</p>
            {{-- Une icône et une couleur du logo par chiffre. --}}
            @php($reperes = ['personnes' => ['personnes', 'bleu'], 'adherents' => ['compte', 'turquoise'], 'cas_assistes' => ['soutien', 'rouge'], 'montant_decaisse' => ['billets', 'orange']])
            <div class="stats">
                @foreach(\App\Services\ChiffresCles::LIBELLES as $cle => $libelle)
                    <x-stat :lib="$libelle" :val="\App\Services\ChiffresCles::formater($cle, $chiffres['valeurs'][$cle])" :icone="$reperes[$cle][0]" :couleur="$reperes[$cle][1]" />
                @endforeach
            </div>
        </div>
    </section>

    <section class="pubsection" id="histoire" aria-labelledby="t-histoire">
        <div class="container">
            <h2 id="t-histoire">Notre histoire</h2>
            <ol class="timeline">
                @foreach($histoire as $etape)
                    <li><span class="annee">{{ $etape[0] }}</span><h3>{{ $etape[1] ?? '' }}</h3><p class="muted">{{ $etape[2] ?? '' }}</p></li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="pubsection" id="objectifs" aria-labelledby="t-objectifs">
        <div class="container">
            <h2 id="t-objectifs">Nos objectifs</h2>
            <div class="steps">
                @foreach($objectifs as $objectif)
                    <section class="card card--serre"><h3>{{ $objectif[0] }}</h3><p class="muted">{{ $objectif[1] ?? '' }}</p></section>
                @endforeach
            </div>
        </div>
    </section>

    @if($bureau->isNotEmpty())
        <section class="pubsection" id="bureau" aria-labelledby="t-bureau">
            <div class="container">
                <h2 id="t-bureau">Les membres du bureau</h2>
                <div class="steps">
                    @foreach($bureau as $membre)
                        <section class="card card--serre"><h3>{{ $membre->name }}</h3><p class="muted">{{ $membre->role_title }}</p></section>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if($documents->isNotEmpty())
        <section class="pubsection" id="documents" aria-labelledby="t-documents">
            <div class="container">
                <h2 id="t-documents">Documents de la mutuelle</h2>
                <div class="steps">
                    @foreach($documents as $document)
                        <section class="card card--serre">
                            <h3>{{ $document->title }}</h3>
                            @if($document->description)<p class="muted">{{ $document->description }}</p>@endif
                            <div class="actions"><a href="{{ route('documents.telecharger', $document) }}" class="btn btn--secondaire btn--petit">Télécharger <span class="small">({{ $document->type() }}, {{ $document->taille() }})</span></a></div>
                        </section>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="pubsection" id="contact" aria-labelledby="t-contact">
        <div class="container">
            <h2 id="t-contact">Nous contacter</h2>
            {{-- Une icône et une couleur du logo par coordonnée, comme pour les chiffres clés. --}}
            @php($reperesContact = ['Adresse' => ['lieu', 'bleu'], 'Téléphone' => ['telephone', 'turquoise'], 'E-mail' => ['enveloppe', 'rouge'], 'Permanence' => ['horloge', 'orange']])
            <div class="steps">
                @foreach($contact as $libelle => $valeur)
                    <section class="card card--serre coord coord--{{ $reperesContact[$libelle][1] }}">
                        <span class="coord-tete"><span class="ico">@include('partials.icone', ['nom' => $reperesContact[$libelle][0]])</span><span class="lib">{{ $libelle }}</span></span>
                        <span class="val">{!! str_replace('@', '<wbr>@', e($valeur)) !!}</span>
                    </section>
                @endforeach
            </div>
        </div>
    </section>

    <section class="pubsection" aria-labelledby="t-adherer">
        <div class="container">
            <section class="card">
                <h2 id="t-adherer">Vous souhaitez adhérer ?</h2>
                <p class="muted">Remplissez la demande en ligne, ou passez voir un gestionnaire. Le gestionnaire vous appelle, vérifie les informations et le frais initial, puis valide votre adhésion. Vous recevez alors votre matricule, qui sert d'identifiant de connexion.</p>
                <div class="actions">
                    <a href="{{ route('adhesion.create') }}" class="btn">Demander mon adhésion</a>
                    <a href="#contact" class="btn btn--secondaire">Voir les coordonnées</a>
                </div>
            </section>
        </div>
    </section>
</x-layouts.public>
