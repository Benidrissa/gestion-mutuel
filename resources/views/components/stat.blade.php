{{-- Avec une icône, la carte prend une couleur du logo : bleu, turquoise, rouge ou orange. --}}
@props(['lib', 'val', 'det' => null, 'negatif' => false, 'icone' => null, 'couleur' => 'bleu'])
<section @class(['stat', 'stat--icone' => $icone, 'stat--'.$couleur => $icone])>
    @if($icone)<span class="ico">@include('partials.icone', ['nom' => $icone])</span>@endif
    <span class="lib">{{ $lib }}</span>
    <span class="val {{ $negatif ? 'negatif' : '' }}">{{ $val }}</span>
    @if($det)<span class="det">{{ $det }}</span>@endif
</section>
