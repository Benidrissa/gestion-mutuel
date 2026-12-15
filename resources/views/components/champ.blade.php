{{-- Champ de saisie avec libellé, aide et erreur. Hauteur 48 px, texte 16 px (pas de zoom sur téléphone). --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'required' => false, 'id' => null, 'class' => ''])
@php
    $id = $id ?? 'f-'.str_replace(['[', ']', '.'], ['-', '', '-'], $name);
    $cle = str_replace(['[', ']'], ['.', ''], $name);
    $erreur = $errors->first($cle);
    $valeur = $type === 'password' ? null : old($cle, $value);
@endphp
<div class="field {{ $erreur ? 'field--erreur' : '' }} {{ $class }}">
    <label for="{{ $id }}">{{ $label }}@if($required) *@endif</label>
    @if($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" class="textarea" @if($required) required @endif @if($hint) aria-describedby="{{ $id }}-aide" @endif @if($erreur) aria-invalid="true" @endif {{ $attributes }}>{{ $valeur }}</textarea>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" class="input {{ $type === 'password' ? 'input--pin' : '' }}" value="{{ $valeur }}" @if($required) required @endif @if($hint) aria-describedby="{{ $id }}-aide" @endif @if($erreur) aria-invalid="true" @endif {{ $attributes }}>
    @endif
    @if($hint)<span class="hint" id="{{ $id }}-aide">{{ $hint }}</span>@endif
    @if($erreur)<span class="erreur">{{ $erreur }}</span>@endif
</div>
