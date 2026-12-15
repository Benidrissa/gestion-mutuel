<x-layouts.public titre="Demande envoyée">
    <div class="container pubsection">
        <div class="narrow col">
            <section class="card">
                <x-badge type="ok">Demande envoyée</x-badge>
                <h1>Votre référence : {{ session('reference') }}</h1>
                <p class="muted">Notez cette référence : elle vous sera demandée par le gestionnaire.</p>
                <ol class="check-list">
                    <li>1. Un gestionnaire vous appelle au {{ session('telephone') }}.</li>
                    <li>2. Vous payez le frais initial auprès de lui.</li>
                    <li>3. Il valide votre adhésion : vous recevez votre matricule, qui sert d’identifiant de connexion.</li>
                </ol>
                @if(session('avec_email'))
                    <p class="note note--ok">Un e-mail de confirmation vous a été envoyé.</p>
                @else
                    <p class="note">Sans e-mail, votre code PIN provisoire vous sera remis par l’administrateur.</p>
                @endif
                <a href="{{ route('accueil') }}" class="btn btn--secondaire">Retour à l’accueil</a>
            </section>
        </div>
    </div>
</x-layouts.public>
