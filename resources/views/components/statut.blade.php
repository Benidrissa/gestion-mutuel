{{-- Badge à partir d'un enum qui a libelle() et badge(). --}}
@props(['valeur'])
<span class="badge badge--{{ $valeur->badge() }}">{{ $valeur->libelle() }}</span>
