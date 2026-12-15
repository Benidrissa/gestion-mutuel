@props(['titre' => null])
<x-layouts.espace :titre="$titre" sous-titre="Espace adhérent" :menu="\App\Support\Navigation::adherent($nonLus ?? 0)">
    <p class="lecture-seule">Vous consultez vos informations. Pour toute modification, contactez le gestionnaire.</p>
    {{ $slot }}
</x-layouts.espace>
