<x-layouts.simple titre="Double vérification">
    <section class="card">
        <div>
            <h1>Double vérification</h1>
            <p class="muted">Compte de gestion : saisissez le code à 6 chiffres affiché par votre application d’authentification.</p>
        </div>
        <x-erreurs />
        <form method="post" action="{{ route('totp.post') }}" class="form">
            @csrf
            <div class="field">
                <label for="code">Code à 6 chiffres</label>
                <input id="code" name="code" class="input input--code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus>
            </div>
            <button type="submit" class="btn btn--plein">Vérifier</button>
        </form>
        <details class="depliant">
            <summary>Téléphone perdu ou changé ?</summary>
            <form method="post" action="{{ route('totp.post') }}" class="form">
                @csrf
                <p class="muted small">Utilisez l’un de vos codes de secours. À défaut, l’administrateur peut réinitialiser votre double vérification ; vous la réactiverez à la connexion suivante.</p>
                <x-champ name="code_secours" label="Code de secours" autocomplete="off" placeholder="0000-0000" />
                <button type="submit" class="btn btn--secondaire">Utiliser le code de secours</button>
            </form>
        </details>
        <p class="note">Le code change toutes les 30 secondes. Aucun SMS n’est envoyé : le code est calculé par l’application, gratuitement et sans connexion.</p>
        @if(session(\App\Services\AppareilService::CLE_DEMANDE))
            <p class="note">Vous avez choisi de rester connecté : après ce code, cet appareil sera mémorisé et vos codes ne lui seront plus demandés, jusqu’à ce que vous vous déconnectiez.</p>
        @endif
        <form method="post" action="{{ route('deconnexion') }}">@csrf<button type="submit" class="linkbtn">Annuler et se déconnecter</button></form>
    </section>
</x-layouts.simple>
