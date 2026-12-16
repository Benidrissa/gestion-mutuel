{{-- Gabarit commun aux espaces adhérent et gestion : en-tête, menu latéral (ordinateur), onglets en bas (téléphone). --}}
@props(['titre' => null, 'sousTitre', 'menu', 'note' => null, 'fil' => []])
@php
    $user = auth()->user();
    $onglets = array_values(array_filter($menu, fn ($e) => $e['onglet']));
    $autres = array_values(array_filter($menu, fn ($e) => ! $e['onglet']));
@endphp
<x-layouts.base :titre="$titre">
<div class="page">
    <header class="topbar">
        <a href="{{ route($menu[0]['route']) }}" class="brand">
            @include('partials.logo')
            <span class="brand-name"><strong>MCSD</strong><span class="brand-sub">{{ $sousTitre }}</span></span>
        </a>
        <div class="topbar-actions">
            <span class="who"><strong>{{ $user->name }}</strong><span>{{ $user->role->libelle() }}</span></span>
            <form method="post" action="{{ route('deconnexion') }}">@csrf<button type="submit" class="linkbtn">Se déconnecter</button></form>
        </div>
    </header>
    <div class="shell">
        <nav aria-label="Menu principal" class="shell-side">
            @foreach($menu as $e)
                <a href="{{ route($e['route']) }}" @if(request()->routeIs($e['actif'])) aria-current="page" @endif>{{ $e['libelle'] }}@if(($e['compteur'] ?? 0) > 0)<span class="compteur">{{ $e['compteur'] }}</span>@endif</a>
            @endforeach
            @if($note)<p class="side-note">{{ $note }}</p>@endif
        </nav>
        <main id="contenu" class="shell-main">
            @if($fil !== [])
                <nav aria-label="Fil d’Ariane" class="fil no-print">
                    <ol>
                        @foreach($fil as $etape)
                            <li>
                                @if($etape['url'])
                                    <a href="{{ $etape['url'] }}">@if($loop->first)@include('partials.icone', ['nom' => 'maison'])@endif{{ $etape['libelle'] }}</a>
                                @else
                                    <span aria-current="page">{{ $etape['libelle'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </nav>
            @endif
            @if(session('ok'))<div class="flash" role="status">{{ session('ok') }}</div>@endif
            @if(session('erreur'))<div class="flash flash--erreur" role="alert">{{ session('erreur') }}</div>@endif
            {{ $slot }}
        </main>
    </div>
    <nav aria-label="Menu (téléphone)" class="tabbar">
        @foreach($onglets as $e)
            <a class="tab" href="{{ route($e['route']) }}" @if(request()->routeIs($e['actif'])) aria-current="page" @endif>
                @include('partials.icone', ['nom' => $e['icone']])
                @if(($e['compteur'] ?? 0) > 0)<span class="n">{{ $e['compteur'] }}</span>@endif
                <span>{{ $e['court'] }}</span>
            </a>
        @endforeach
        @if(count($autres) > 0)
            <details class="more">
                <summary>@include('partials.icone', ['nom' => 'plus'])<span>Plus</span></summary>
                <nav aria-label="Autres rubriques" class="more-panel">
                    @foreach($autres as $e)<a href="{{ route($e['route']) }}">{{ $e['libelle'] }}</a>@endforeach
                    <form method="post" action="{{ route('deconnexion') }}">@csrf<button type="submit">Se déconnecter</button></form>
                </nav>
            </details>
        @endif
    </nav>
</div>
</x-layouts.base>
