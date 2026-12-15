@props(['titre' => null])
<x-layouts.espace :titre="$titre" sous-titre="Espace de gestion" :menu="\App\Support\Navigation::gestion(auth()->user(), $demandesATraiter ?? 0)" note="Seuls les comptes de gestion peuvent saisir ou modifier des informations. Double vérification obligatoire.">
    {{ $slot }}
</x-layouts.espace>
