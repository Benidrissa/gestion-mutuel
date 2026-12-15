{{-- Pages de connexion et assimilées : en-tête public, contenu centré. --}}
@props(['titre' => null])
<x-layouts.public :titre="$titre" robots="noindex">
    <div class="container pubsection">
        <div class="narrow">
            @if(session('ok'))<div class="flash" role="status">{{ session('ok') }}</div>@endif
            @if(session('erreur'))<div class="flash flash--erreur" role="alert">{{ session('erreur') }}</div>@endif
            {{ $slot }}
        </div>
    </div>
</x-layouts.public>
