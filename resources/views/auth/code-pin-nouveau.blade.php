<x-layouts.simple :titre="$type === 'activation' ? 'Activer mon espace' : 'Nouveau code PIN'">
    <section class="card">
        <h1>{{ $type === 'activation' ? 'Choisissez votre code PIN' : 'Choisissez un nouveau code PIN' }}</h1>
        @if(! $valable)
            <p class="note note--alert">Ce lien n’est plus valable : il a expiré ou a déjà servi.</p>
            <a href="{{ route('pin.oublie') }}" class="btn btn--secondaire">Demander un nouveau lien</a>
        @else
            @if($type === 'activation')<p class="muted">Votre identifiant de connexion est votre matricule. Personne ne vous demandera jamais votre code PIN, pas même le gestionnaire.</p>@endif
            <x-erreurs />
            <form method="post" action="{{ $action }}" class="form">
                @csrf
                <x-champ name="pin" type="password" label="Nouveau code PIN" required inputmode="numeric" autocomplete="new-password" />
                <x-champ name="pin_confirmation" type="password" label="Confirmer le code PIN" required inputmode="numeric" autocomplete="new-password" />
                @include('partials.regles-pin')
                <button type="submit" class="btn btn--plein">Enregistrer et me connecter</button>
            </form>
        @endif
    </section>
</x-layouts.simple>
