<x-layouts.base titre="Erreur du site">
<div class="page">
    <main id="contenu" class="container pubsection">
        <div class="narrow col">
            <section class="card">
                <span class="muted small">Erreur 500</span>
                <h1>Erreur du site</h1>
                <p class="muted">Un problème est survenu de notre côté. Réessayez dans quelques minutes.</p>
                <div class="actions">
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn btn--secondaire">Revenir en arrière</a>
                    <a href="{{ url('/') }}" class="btn">Accueil du site</a>
                </div>
            </section>
        </div>
    </main>
</div>
</x-layouts.base>
