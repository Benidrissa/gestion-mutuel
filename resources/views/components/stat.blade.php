@props(['lib', 'val', 'det' => null, 'negatif' => false])
<section class="stat">
    <span class="lib">{{ $lib }}</span>
    <span class="val {{ $negatif ? 'negatif' : '' }}">{{ $val }}</span>
    @if($det)<span class="det">{{ $det }}</span>@endif
</section>
