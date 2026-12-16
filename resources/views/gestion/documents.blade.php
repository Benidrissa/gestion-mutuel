<x-layouts.gestion titre="Documents">
    <div class="pagehead">
        <div>
            <h1>Documents</h1>
            <p>Statuts, règlement intérieur, procès-verbaux… à télécharger sur le site public ou dans l’espace adhérent. Réservé à l’administrateur principal.</p>
        </div>
    </div>
    <x-erreurs />

    <section class="card">
        <h2>Documents déposés</h2>
        @if($documents->isEmpty())
            <p class="vide">Aucun document pour le moment. Ajoutez le premier ci-dessous.</p>
        @else
            <div class="table-wrap">
                <table class="t">
                    <thead><tr><th scope="col">Document</th><th scope="col">Qui peut le télécharger</th><th scope="col">Fichier</th><th scope="col">Mis à jour le</th><th scope="col">Actions</th></tr></thead>
                    <tbody>
                        {{-- Un seul élément par case : sur téléphone, la case est en flex et mettrait le détail à côté du titre. --}}
                        @foreach($documents as $d)
                            <tr>
                                <td><span>{{ $d->title }}@if($d->description)<br><span class="muted small">{{ $d->description }}</span>@endif</span></td>
                                <td data-label="Qui peut le télécharger"><x-badge :type="$d->visibility->badge()">{{ $d->visibility->court() }}</x-badge></td>
                                <td data-label="Fichier"><span>{{ $d->type() }} · {{ $d->taille() }}@if($d->original_name)<br><span class="muted small">{{ $d->original_name }}</span>@endif</span></td>
                                <td data-label="Mis à jour le">{{ date_fr($d->updated_at) }}</td>
                                <td data-label="Actions">
                                    <div class="actions">
                                        <a href="{{ route('gestion.documents.fichier', $d) }}">Télécharger</a>
                                        <a href="{{ route('gestion.documents.edit', $d) }}">Modifier</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="muted small">« Site public » : tout le monde peut le télécharger, sans compte. « Adhérents » : seulement les adhérents connectés, depuis leur tableau de bord. Pour retirer un document, choisissez « Personne » dans Modifier : il n’est plus téléchargeable mais reste dans la liste.</p>
    </section>

    <section class="card">
        <h2>Ajouter un document</h2>
        <form method="post" action="{{ route('gestion.documents.store') }}" enctype="multipart/form-data" class="form">
            @csrf
            <x-champ name="fichier" type="file" label="Fichier" required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                hint="PDF de préférence (ou photo JPG, PNG), {{ \App\Services\DocumentService::TAILLE_MAX_MO }} Mo au plus." />
            <div class="fields fields--2">
                <x-champ name="title" label="Titre affiché" required maxlength="150" hint="Par exemple : Statuts de la mutuelle (adoptés le 12/03/2024)." />
                <x-liste name="visibility" label="Qui peut le télécharger ?" :options="$visibilites" value="public" required />
            </div>
            <x-champ name="description" type="textarea" label="Courte description (facultative)" maxlength="500" rows="2" />
            <p class="note note--warn">Un document du site public peut être lu par n’importe qui. S’il contient des données personnelles (noms d’adhérents, numéros, montants payés), réservez-le aux adhérents connectés ou retirez-les du document.</p>
            <button type="submit" class="btn">Mettre en ligne</button>
        </form>
    </section>
</x-layouts.gestion>
