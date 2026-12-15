<?php

namespace App\Http\Controllers\Gestion;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Journal des saisies (administrateur) : qui, quand, quoi, avant, après. */
class JournalController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('action', ''));
        $par = $request->integer('par');

        return view('gestion.journal', [
            'lignes' => AuditLog::with('user')
                ->when($q !== '', fn ($w) => $w->where('action', 'like', $q.'%'))
                ->when($par, fn ($w) => $w->where('user_id', $par))
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(50)->withQueryString(),
            'action' => $q,
            'par' => $par,
            'comptes' => User::where('role', '!=', 'adherent')->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }
}
