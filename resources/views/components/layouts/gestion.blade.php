{{-- $fil : étapes du fil d'Ariane après « Accueil » ([libellé, lien]), si la page veut les nommer elle-même (voir Navigation::fil). --}}
@props(['titre' => null, 'fil' => null])
@php $menu = \App\Support\Navigation::gestion(auth()->user(), $demandesATraiter ?? 0); @endphp
<x-layouts.espace :titre="$titre" sous-titre="Espace de gestion" :menu="$menu" :fil="\App\Support\Navigation::fil($menu, $titre, $fil)" note="Seuls les comptes de gestion peuvent saisir ou modifier des informations. Double vérification obligatoire.">
    {{ $slot }}
</x-layouts.espace>
