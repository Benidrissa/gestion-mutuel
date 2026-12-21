<x-layouts.simple titre="Connexion">
    <section class="card">
        <div>
            <h1>Connexion à votre espace</h1>
            <p class="muted">Adhérents, gestionnaires et administrateur utilisent la même page.</p>
        </div>
        <x-erreurs />
        <form method="post" action="{{ route('connexion.post') }}" class="form">
            @csrf
            <x-champ name="login" label="Matricule ou e-mail" required autocomplete="username" autocapitalize="characters" placeholder="ex. MCSD-0042 ou nom@exemple.com" hint="Votre matricule figure sur votre reçu d’adhésion. Il ne change pas si vous changez de numéro." />
            <x-champ name="pin" type="password" label="Code PIN" required inputmode="numeric" autocomplete="current-password" hint="Au moins 4 chiffres. Après 5 essais erronés, l’accès est bloqué 15 minutes." />
            <x-case name="rester_connecte" label="Rester connecté sur cet appareil" hint="Votre code ne sera plus demandé sur cet appareil, sauf si vous vous déconnectez. Décochez la case sur un appareil partagé (cybercafé, téléphone d’un proche)." :checked="true" />
            <button type="submit" class="btn btn--plein">Se connecter</button>
            <a href="{{ route('pin.oublie') }}">Code PIN oublié ?</a>
        </form>
        <p class="note">Première connexion ? Ouvrez l’e-mail d’activation et choisissez votre code PIN. Sans adresse e-mail, utilisez le code provisoire remis par le gestionnaire : il vous sera demandé de le changer.</p>
    </section>
</x-layouts.simple>
