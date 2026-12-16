@props(['titre' => null, 'robots' => 'index'])
<x-layouts.base :titre="$titre" :robots="$robots">
<div class="page">
    <header class="topbar topbar--public">
        <a href="{{ route('accueil') }}" class="brand">
            @include('partials.logo')
            <span class="brand-name"><strong>MCSD</strong><span class="brand-sub">{{ config('mcsd.nom') }}</span></span>
        </a>
        <div class="topbar-actions">
            <nav aria-label="Site public" class="pubnav">
                <a href="{{ route('accueil') }}#histoire">Notre histoire</a>
                <a href="{{ route('accueil') }}#objectifs">Objectifs</a>
                @if($afficherBureau ?? false)<a href="{{ route('accueil') }}#bureau">Le bureau</a>@endif
                @if($afficherDocuments ?? false)<a href="{{ route('accueil') }}#documents">Documents</a>@endif
                <a href="{{ route('accueil') }}#contact">Contact</a>
            </nav>
            <a href="{{ Route::has('connexion') ? route('connexion') : '#' }}" class="btn">Espace membre</a>
            <details class="pubmenu">
                <summary aria-label="Menu">@include('partials.icone', ['nom' => 'menu'])</summary>
                <nav aria-label="Site public (téléphone)" class="pubmenu-panel">
                    <a href="{{ route('accueil') }}#histoire">Notre histoire</a>
                    <a href="{{ route('accueil') }}#objectifs">Objectifs</a>
                    @if($afficherBureau ?? false)<a href="{{ route('accueil') }}#bureau">Le bureau</a>@endif
                    @if($afficherDocuments ?? false)<a href="{{ route('accueil') }}#documents">Documents</a>@endif
                    <a href="{{ route('accueil') }}#contact">Contact</a>
                    @if(Route::has('adhesion.create'))<a href="{{ route('adhesion.create') }}">Demander mon adhésion</a>@endif
                </nav>
            </details>
        </div>
    </header>
    <main id="contenu" class="public-main">
        {{ $slot }}
    </main>
    <footer class="footer">
        <div class="container">
            <span>© {{ now()->year }} {{ config('mcsd.nom') }} — <em class="slogan">{{ config('mcsd.slogan') }}</em></span>
            <span>
                @if(Route::has('donnees')) <a href="{{ route('donnees') }}">Données personnelles</a> · @endif
                <a href="{{ Route::has('connexion') ? route('connexion') : '#' }}">Espace membre</a>
            </span>
        </div>
    </footer>
</div>
</x-layouts.base>
