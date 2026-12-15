<x-layouts.base titre="Page expirée">
<div class="page">
    <main id="contenu" class="container pubsection">
        <div class="narrow col">
            <section class="card">
                <span class="muted small">Erreur 419</span>
                <h1>Page expirée</h1>
                <p class="muted">Le formulaire a expiré. Revenez en arrière, rechargez la page et recommencez.</p>
                <div class="actions">
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn btn--secondaire">Revenir en arrière</a>
                    <a href="{{ url('/') }}" class="btn">Accueil du site</a>
                </div>
            </section>
        </div>
    </main>
</div>
</x-layouts.base>
