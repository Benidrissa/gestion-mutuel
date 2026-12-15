<?php

namespace App\Http\Controllers\Gestion;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class AccueilController extends Controller
{
    public function index(): View
    {
        return view('gestion.accueil');
    }
}
