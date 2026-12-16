<?php

namespace App\Http\Controllers\Gestion;

use App\Enums\VisibiliteDocument;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\DocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents à télécharger (administrateur principal) : statuts, règlement intérieur,
 * procès-verbaux… mis en ligne sur le site public ou dans l'espace adhérent.
 */
class DocumentController extends Controller
{
    public function index(): View
    {
        return view('gestion.documents', [
            'documents' => Document::orderByRaw("CASE visibility WHEN 'retire' THEN 1 ELSE 0 END")->orderBy('position')->orderBy('id')->get(),
            'visibilites' => self::visibilites(),
        ]);
    }

    public function store(Request $request, DocumentService $documents): RedirectResponse
    {
        $v = $this->valider($request, fichierObligatoire: true);
        $document = $documents->ajouter($v, $request->file('fichier'), $request->user());

        return redirect()->route('gestion.documents.index')->with('ok', "« {$document->title} » ajouté. ".self::ouLeTrouver($document));
    }

    public function edit(Document $document): View
    {
        return view('gestion.document-modifier', ['document' => $document, 'visibilites' => self::visibilites()]);
    }

    public function update(Request $request, Document $document, DocumentService $documents): RedirectResponse
    {
        $v = $this->valider($request, fichierObligatoire: false);
        $documents->modifier($document, $v, $request->file('fichier'), $request->user());

        return redirect()->route('gestion.documents.index')->with('ok', "« {$document->title} » mis à jour. ".self::ouLeTrouver($document));
    }

    public function telecharger(Document $document, DocumentService $documents): StreamedResponse
    {
        return $documents->telecharger($document);
    }

    private function valider(Request $request, bool $fichierObligatoire): array
    {
        $max = DocumentService::TAILLE_MAX_MO;

        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'visibility' => ['required', Rule::enum(VisibiliteDocument::class)],
            'fichier' => [$fichierObligatoire ? 'required' : 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.($max * 1024)],
        ], [
            'fichier.required' => 'Choisissez le fichier à mettre en ligne.',
            'fichier.mimes' => 'Le document doit être un PDF ou une image (JPG, PNG). Depuis Word : Fichier → Enregistrer sous → PDF.',
            'fichier.max' => "Le document ne doit pas dépasser {$max} Mo : enregistrez-le en PDF compressé, ou scannez-le en noir et blanc.",
            // Fichier refusé par PHP avant l'application (limite du serveur) : le plus souvent, il est trop lourd.
            'fichier.uploaded' => "Le document n'a pas pu être envoyé : il dépasse sans doute {$max} Mo. Enregistrez-le en PDF compressé, puis réessayez.",
        ], ['title' => 'titre', 'visibility' => 'qui peut le télécharger', 'fichier' => 'document']);
    }

    private static function ouLeTrouver(Document $document): string
    {
        return match ($document->visibility) {
            VisibiliteDocument::Public => 'Il se télécharge depuis le site public et l’espace adhérent.',
            VisibiliteDocument::Adherents => 'Seuls les adhérents connectés peuvent le télécharger, depuis leur espace.',
            VisibiliteDocument::Retire => 'Il est retiré : plus personne ne peut le télécharger.',
        };
    }

    /** @return array<string, string> */
    private static function visibilites(): array
    {
        return collect(VisibiliteDocument::cases())->mapWithKeys(fn ($v) => [$v->value => $v->libelle()])->all();
    }
}
