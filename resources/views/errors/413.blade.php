<x-layouts.base titre="Fichier trop lourd">
<div class="page">
    <main id="contenu" class="container pubsection">
        <div class="narrow col">
            <section class="card">
                <span class="muted small">Erreur 413</span>
                <h1>Fichier trop lourd</h1>
                <p class="muted">Le fichier envoyé dépasse la taille acceptée par le serveur. Revenez en arrière et choisissez un fichier plus léger (la taille maximale est indiquée sous le champ du formulaire) : un PDF compressé, ou un document scanné en noir et blanc.</p>
                <div class="actions">
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn btn--secondaire">Revenir en arrière</a>
                    <a href="{{ url('/') }}" class="btn">Accueil du site</a>
                </div>
            </section>
        </div>
    </main>
</div>
</x-layouts.base>
