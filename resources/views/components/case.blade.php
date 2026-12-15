{{-- Case à cocher agrandie (24 px), zone à toucher de 44 px. --}}
@props(['name', 'label', 'hint' => null, 'checked' => false, 'value' => '1', 'id' => null])
@php
    $id = $id ?? 'f-'.str_replace(['[', ']', '.'], ['-', '', '-'], $name);
    $cle = str_replace(['[', ']'], ['.', ''], $name);
    $coche = old() ? (bool) old($cle) : $checked;
@endphp
<label class="check" for="{{ $id }}">
    <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" @checked($coche) {{ $attributes }}>
    <span class="check-txt">{{ $label }}@if($hint)<small>{{ $hint }}</small>@endif</span>
</label>
