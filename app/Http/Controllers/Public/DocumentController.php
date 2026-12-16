<?php

namespace App\Http\Controllers\Public;

use App\Enums\VisibiliteDocument;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\DocumentService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Documents du site public : seuls ceux que l'administrateur a ouverts à tout le monde. */
class DocumentController extends Controller
{
    public function telecharger(Document $document, DocumentService $documents): StreamedResponse
    {
        abort_unless($document->visibility === VisibiliteDocument::Public, 404);

        return $documents->telecharger($document);
    }
}
