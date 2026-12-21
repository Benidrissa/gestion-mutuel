<x-layouts.adherent titre="Mon compte">
    <div class="pagehead"><h1>Mon compte</h1></div>
    <div class="grid2">
        <section class="card">
            <div><h2>Mes informations</h2><p class="muted small">Pour corriger une information, contactez le gestionnaire.</p></div>
            <dl class="infos">
                <dt>Nom et prénom</dt><dd>{{ $adherent->nom_complet }}</dd>
                <dt>Matricule</dt><dd>{{ $adherent->matricule }}</dd>
                <dt>Identifiant de connexion</dt><dd>{{ $user->login }} (votre matricule)</dd>
                <dt>Téléphone principal</dt><dd>{{ tel_masque($adherent->telephonePrincipal()?->number) }}</dd>
                <dt>Second numéro</dt><dd>{{ tel_masque($adherent->secondTelephone()?->number) }}@if($adherent->secondTelephone()?->owner_label) ({{ $adherent->secondTelephone()->owner_label }})@endif</dd>
                <dt>E-mail</dt><dd>{{ $adherent->email ?? 'non renseigné' }}</dd>
                <dt>Date d'adhésion</dt><dd>{{ date_fr($adherent->joined_on) }}</dd>
            </dl>
            <p class="note">Vous changez de numéro ? Prévenez le gestionnaire pour qu’il puisse toujours vous joindre. Votre identifiant de connexion reste le même.</p>
        </section>
        <section class="card">
            <h2>Changer mon code PIN</h2>
            <x-erreurs />
            <form method="post" action="{{ route('espace.compte.pin') }}" class="form">
                @csrf
                <x-champ name="pin_actuel" type="password" label="Code PIN actuel" required inputmode="numeric" autocomplete="current-password" />
                <x-champ name="pin" type="password" label="Nouveau code PIN" required inputmode="numeric" autocomplete="new-password" />
                <x-champ name="pin_confirmation" type="password" label="Confirmer le nouveau code PIN" required inputmode="numeric" autocomplete="new-password" />
                @include('partials.regles-pin')
                <button type="submit" class="btn">Enregistrer</button>
            </form>
            <p class="muted small">Code PIN actuel oublié ? Déconnectez-vous puis utilisez « Code PIN oublié ? » sur la page de connexion.</p>
            <p class="note">Téléphone perdu, volé ou prêté ? Changez votre code PIN : vos autres appareils restés connectés sont déconnectés et devront saisir le nouveau code.</p>
        </section>
    </div>
</x-layouts.adherent>
