<?php

namespace App\Http\Controllers\Adherent;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccueilController extends Controller
{
    public function index(Request $request): View
    {
        return view('adherent.accueil', ['adherent' => $request->user()->adherent]);
    }
}
