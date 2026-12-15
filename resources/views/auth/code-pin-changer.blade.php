<x-layouts.simple titre="Changer votre code provisoire">
    <section class="card">
        <h1>Choisissez votre code PIN</h1>
        <p class="muted">Vous vous êtes connecté avec un code provisoire. Choisissez maintenant votre propre code : il remplace le code provisoire.</p>
        <x-erreurs />
        <form method="post" action="{{ route('pin.changer.post') }}" class="form">
            @csrf
            <x-champ name="pin" type="password" label="Nouveau code PIN" required inputmode="numeric" autocomplete="new-password" />
            <x-champ name="pin_confirmation" type="password" label="Confirmer le code PIN" required inputmode="numeric" autocomplete="new-password" />
            @include('partials.regles-pin')
            <button type="submit" class="btn btn--plein">Enregistrer</button>
        </form>
        <form method="post" action="{{ route('deconnexion') }}">@csrf<button type="submit" class="linkbtn">Se déconnecter</button></form>
    </section>
</x-layouts.simple>
