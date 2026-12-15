<x-layouts.public titre="Données personnelles">
    <div class="container pubsection">
        <div class="narrow col">
            <h1>Données personnelles</h1>
            <section class="card">
                @foreach(preg_split('/\R{2,}/', $texte) as $paragraphe)
                    <p>{{ $paragraphe }}</p>
                @endforeach
            </section>
        </div>
    </div>
</x-layouts.public>
