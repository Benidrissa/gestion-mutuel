<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use App\Support\Journal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents à télécharger (statuts, règlement intérieur…) : dépôt, modification et envoi du
 * fichier. Les fichiers sont rangés hors du dossier public sous un nom aléatoire ; un fichier
 * remplacé reste sur le serveur (rien n'est supprimé, le journal garde l'ancien chemin).
 */
class DocumentService
{
    public const DOSSIER = 'documents';

    /** Taille maximale d'un document (statuts scannés…). Le PHP du serveur doit accepter un peu plus (32 Mo). */
    public const TAILLE_MAX_MO = 16;

    /** @param  array{title: string, description?: ?string, visibility: string}  $champs */
    public function ajouter(array $champs, UploadedFile $fichier, User $par): Document
    {
        $document = Journal::avec('document.ajoute', null, fn () => Document::create([
            'title' => $champs['title'],
            'description' => $champs['description'] ?? null,
            'visibility' => $champs['visibility'],
            ...$this->ranger($fichier),
            'position' => (int) Document::max('position') + 1,
            'created_by' => $par->id,
            'updated_by' => $par->id,
        ]));
        Journal::enregistrer('document.ajoute', $document, null, $this->resume($document), null, $par);

        return $document;
    }

    /** @param  array{title: string, description?: ?string, visibility: string}  $champs */
    public function modifier(Document $document, array $champs, ?UploadedFile $fichier, User $par): Document
    {
        $avant = $this->resume($document);
        Journal::avec('document.modifie', null, fn () => $document->update([
            'title' => $champs['title'],
            'description' => $champs['description'] ?? null,
            'visibility' => $champs['visibility'],
            ...($fichier ? $this->ranger($fichier) : []),
            'updated_by' => $par->id,
        ]));
        $apres = $this->resume($document);
        if ($apres !== $avant) {
            Journal::enregistrer('document.modifie', $document, $avant, $apres, null, $par);
        }

        return $document;
    }

    /** Envoie le fichier en téléchargement, sous un nom tiré du titre. */
    public function telecharger(Document $document): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->download($document->file_path, $document->nomTelechargement());
    }

    /** @return array{file_path: string, file_extension: string, file_size: int, original_name: string} */
    private function ranger(UploadedFile $fichier): array
    {
        $chemin = $fichier->store(self::DOSSIER, 'local'); // stockage privé (storage/app/private)
        if (! $chemin) {
            throw new RuntimeException("Impossible d'enregistrer le document sur le serveur.");
        }
        $extension = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));

        return [
            'file_path' => $chemin,
            'file_extension' => $extension === 'jpeg' ? 'jpg' : $extension,
            'file_size' => (int) $fichier->getSize(),
            'original_name' => mb_substr($fichier->getClientOriginalName(), 0, 255),
        ];
    }

    private function resume(Document $document): array
    {
        return [
            'titre' => $document->title,
            'description' => $document->description,
            'visibilite' => $document->visibility->value,
            'fichier' => $document->file_path,
        ];
    }
}
