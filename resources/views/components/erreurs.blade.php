@if($errors->any())
    <div class="erreurs" role="alert">
        <strong>Le formulaire contient {{ $errors->count() > 1 ? $errors->count().' erreurs' : 'une erreur' }} :</strong>
        <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
