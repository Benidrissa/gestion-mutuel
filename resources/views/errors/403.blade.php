<x-layouts.base titre="Accès refusé">
<div class="page">
    <main id="contenu" class="container pubsection">
        <div class="narrow col">
            <section class="card">
                <span class="muted small">Erreur 403</span>
                <h1>Accès refusé</h1>
                <p class="muted">Votre compte ne permet pas d'ouvrir cette page.</p>
                <div class="actions">
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn btn--secondaire">Revenir en arrière</a>
                    <a href="{{ url('/') }}" class="btn">Accueil du site</a>
                </div>
            </section>
        </div>
    </main>
</div>
</x-layouts.base>
