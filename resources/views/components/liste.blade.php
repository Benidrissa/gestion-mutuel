{{-- Liste déroulante. $options : [valeur => libellé]. --}}
@props(['name', 'label', 'options' => [], 'value' => null, 'hint' => null, 'required' => false, 'vide' => null, 'id' => null, 'class' => ''])
@php
    $id = $id ?? 'f-'.str_replace(['[', ']', '.'], ['-', '', '-'], $name);
    $cle = str_replace(['[', ']'], ['.', ''], $name);
    $erreur = $errors->first($cle);
    $choisi = (string) old($cle, $value instanceof \BackedEnum ? $value->value : $value);
@endphp
<div class="field {{ $erreur ? 'field--erreur' : '' }} {{ $class }}">
    <label for="{{ $id }}">{{ $label }}@if($required) *@endif</label>
    <select id="{{ $id }}" name="{{ $name }}" class="select" @if($required) required @endif @if($erreur) aria-invalid="true" @endif {{ $attributes }}>
        @if($vide !== null)<option value="">{{ $vide }}</option>@endif
        @foreach($options as $valeur => $libelle)
            <option value="{{ $valeur }}" @selected($choisi === (string) $valeur)>{{ $libelle }}</option>
        @endforeach
    </select>
    @if($hint)<span class="hint">{{ $hint }}</span>@endif
    @if($erreur)<span class="erreur">{{ $erreur }}</span>@endif
</div>
