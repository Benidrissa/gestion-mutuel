<x-layouts.base titre="Trop de demandes">
<div class="page">
    <main id="contenu" class="container pubsection">
        <div class="narrow col">
            <section class="card">
                <span class="muted small">Erreur 429</span>
                <h1>Trop de demandes</h1>
                <p class="muted">Patientez un peu avant de réessayer.</p>
                <div class="actions">
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn btn--secondaire">Revenir en arrière</a>
                    <a href="{{ url('/') }}" class="btn">Accueil du site</a>
                </div>
            </section>
        </div>
    </main>
</div>
</x-layouts.base>
