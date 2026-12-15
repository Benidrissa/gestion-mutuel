<x-layouts.simple titre="Code PIN oublié">
    <a href="{{ route('connexion') }}" class="retour">← Retour à la connexion</a>
    <section class="card">
        <div>
            <h1>Code PIN oublié</h1>
            <p class="muted">Recevez un lien par e-mail, puis choisissez un nouveau code.</p>
        </div>
        <x-erreurs />
        <form method="post" action="{{ route('pin.oublie.post') }}" class="form">
            @csrf
            <x-champ name="login" label="Matricule ou e-mail" required autocomplete="username" placeholder="MCSD-0042" />
            <button type="submit" class="btn btn--plein">Envoyer le lien</button>
        </form>
    </section>
    <section class="card card--doux">
        <h2>Pas d’adresse e-mail ?</h2>
        <p class="muted">Passez voir l’administrateur, ou appelez-le. Il vérifie votre identité (en personne, ou en vous rappelant à un numéro enregistré dans votre fiche, avec votre date de naissance et le nom de votre ayant droit), puis vous remet un code PIN provisoire, valable 48 heures, que vous changez à votre première connexion.</p>
        <p class="muted small">Comptes de gestion : même lien par e-mail ; la double vérification reste demandée ensuite.</p>
    </section>
</x-layouts.simple>
