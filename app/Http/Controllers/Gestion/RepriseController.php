<?php

namespace App\Http\Controllers\Gestion;

use App\Http\Controllers\Controller;
use App\Services\ImportService;
use App\Services\ModeleImport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Reprise des données (P22), gestionnaire et administrateur : télécharger le modèle Excel, déposer le classeur
 * rempli (vérifié sans rien enregistrer), puis confirmer l'import. Le fichier déposé reste sur le
 * disque local (non public) jusqu'à l'import, l'abandon ou la tâche quotidienne du lendemain.
 */
class RepriseController extends Controller
{
    private const SESSION = 'reprise';

    public function index(Request $request, ImportService $import): View
    {
        $depot = $this->depot($request);

        return view('gestion.reprise', [
            'depot' => $depot,
            'rapport' => $depot ? $import->classeur($this->chemin($depot), essai: true) : null,
            'max' => ImportService::MAX_LIGNES,
        ]);
    }

    public function modele(ModeleImport $modele): Response
    {
        return response($modele->contenu(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.ModeleImport::NOM_FICHIER.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function verifier(Request $request): RedirectResponse
    {
        $request->validate(['fichier' => ['required', 'file', 'max:5120', 'extensions:xlsx']], [
            'fichier.required' => 'Choisissez le classeur rempli (fichier .xlsx).',
            'fichier.uploaded' => 'Le fichier n’a pas pu être reçu : réessayez, ou découpez-le s’il est volumineux.',
            'fichier.file' => 'Le fichier n’a pas pu être reçu : réessayez.',
            'fichier.max' => 'Le fichier dépasse 5 Mo : découpez-le en plusieurs classeurs.',
            'fichier.extensions' => 'Le fichier doit être un classeur Excel (.xlsx) : dans Excel, « Enregistrer sous » puis « Classeur Excel ».',
        ]);
        $this->oublier($request);

        $fichier = $request->file('fichier');
        $nom = Str::random(40).'.xlsx';
        $fichier->storeAs(ImportService::DOSSIER, $nom, 'local');
        $request->session()->put(self::SESSION, [
            'fichier' => $nom,
            'nom' => Str::limit($fichier->getClientOriginalName(), 120),
            'depose' => now()->toIso8601String(),
            'empreinte' => hash_file('sha256', Storage::disk('local')->path(ImportService::DOSSIER.'/'.$nom)),
        ]);

        return redirect()->to(route('gestion.reprise.index').'#verification');
    }

    public function importer(Request $request, ImportService $import): RedirectResponse
    {
        $depot = $this->depot($request);
        if (! $depot || ! hash_equals($depot['empreinte'], (string) $request->input('empreinte'))) {
            return redirect()->route('gestion.reprise.index')->with('erreur', 'Aucun fichier vérifié en attente : déposez à nouveau le classeur.');
        }

        // Le fichier est d'abord mis de côté : un double envoi ne peut pas importer deux fois.
        $chemin = $this->chemin($depot);
        $enCours = $chemin.'.import';
        if (! @rename($chemin, $enCours)) {
            return redirect()->route('gestion.reprise.index')->with('erreur', 'Ce fichier est déjà en cours d’import.');
        }
        @set_time_limit(300);
        try {
            $rapport = $import->classeur($enCours, motif: "Reprise des données ({$depot['nom']})");
        } catch (Throwable $e) {
            @rename($enCours, $chemin);
            throw $e;
        }

        if (! $rapport->importe) {
            // Les données ont changé depuis la vérification (un matricule saisi entre-temps…).
            @rename($enCours, $chemin);

            return redirect()->to(route('gestion.reprise.index').'#verification')
                ->with('erreur', 'Rien n’a été importé : le fichier contient maintenant des erreurs (des données ont changé depuis la vérification).');
        }
        @unlink($enCours);
        $request->session()->forget(self::SESSION);

        return redirect()->route('gestion.adherents.index')->with('ok', "Import terminé : {$rapport->resume()}. "
            .'Pour ouvrir l’espace en ligne d’un adhérent, passez par sa fiche (Accès en ligne).');
    }

    public function annuler(Request $request): RedirectResponse
    {
        $this->oublier($request);

        return redirect()->route('gestion.reprise.index')->with('ok', 'Fichier retiré : rien n’a été importé.');
    }

    /** @return array{fichier: string, nom: string, depose: string, empreinte: string}|null */
    private function depot(Request $request): ?array
    {
        $depot = $request->session()->get(self::SESSION);
        if (! is_array($depot) || ! Storage::disk('local')->exists(ImportService::DOSSIER.'/'.$depot['fichier'])) {
            return null;
        }
        $depot['depose'] = CarbonImmutable::parse($depot['depose']);

        return $depot;
    }

    private function chemin(array $depot): string
    {
        return Storage::disk('local')->path(ImportService::DOSSIER.'/'.$depot['fichier']);
    }

    private function oublier(Request $request): void
    {
        $depot = $request->session()->pull(self::SESSION);
        if (is_array($depot)) {
            Storage::disk('local')->delete(ImportService::DOSSIER.'/'.$depot['fichier']);
        }
    }
}
