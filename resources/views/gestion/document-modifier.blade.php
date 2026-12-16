<x-layouts.gestion titre="Modifier un document">
    <a href="{{ route('gestion.documents.index') }}" class="retour">← Retour aux documents</a>
    <div class="pagehead"><div><h1>Modifier un document</h1><p>{{ $document->title }} · mis à jour le {{ date_fr($document->updated_at) }}</p></div></div>
    <x-erreurs />
    <section class="card">
        <form method="post" action="{{ route('gestion.documents.update', $document) }}" enctype="multipart/form-data" class="form">
            @csrf @method('put')
            <div class="fields fields--2">
                <x-champ name="title" label="Titre affiché" required maxlength="150" :value="$document->title" />
                <x-liste name="visibility" label="Qui peut le télécharger ?" :options="$visibilites" :value="$document->visibility" required />
            </div>
            <x-champ name="description" type="textarea" label="Courte description (facultative)" maxlength="500" rows="2" :value="$document->description" />
            <x-champ name="fichier" type="file" label="Remplacer le fichier (facultatif)" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                hint="Fichier actuel : {{ $document->original_name ?? $document->nomTelechargement() }} ({{ $document->type() }}, {{ $document->taille() }}). Laissez vide pour le garder. PDF, JPG ou PNG, 5 Mo au plus." />
            <div class="actions">
                <button type="submit" class="btn">Enregistrer</button>
                <a href="{{ route('gestion.documents.fichier', $document) }}">Télécharger le fichier actuel</a>
            </div>
        </form>
    </section>
</x-layouts.gestion>
