<x-layouts.simple titre="Codes de secours">
    <section class="card">
        <x-badge type="ok">Double vérification activée</x-badge>
        <h1>Vos codes de secours</h1>
        <p class="note note--warn">Notez ces 8 codes maintenant et gardez-les en lieu sûr, hors du téléphone. Chacun ne sert qu’une fois. Ils ne seront plus jamais affichés.</p>
        <div class="codes-secours">@foreach($codes as $code)<span>{{ $code }}</span>@endforeach</div>
        <a href="{{ route('gestion.accueil') }}" class="btn btn--plein">J’ai noté mes codes, continuer</a>
    </section>
</x-layouts.simple>
