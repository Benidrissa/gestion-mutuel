<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AccesService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Double vérification (TOTP) des comptes de gestion : activation obligatoire à la première
 * connexion (QR code généré sur le serveur, 8 codes de secours), puis un code à chaque connexion.
 */
class DoubleVerificationController extends Controller
{
    public function create(Request $request, AccesService $acces): View|RedirectResponse
    {
        $user = $request->user();
        if ($request->session()->get('totp_verifie') === $user->id) {
            return redirect()->route('gestion.accueil');
        }
        if ($user->totpActive()) {
            return view('auth.double-verification');
        }

        $secret = $request->session()->get('totp_secret_temp') ?? $acces->nouveauSecret();
        $request->session()->put('totp_secret_temp', $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($acces->urlTotp($user, $secret));

        return view('auth.double-verification-activation', [
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($svg),
            'cle' => trim(chunk_split($secret, 4, ' ')),
        ]);
    }

    public function store(Request $request, AccesService $acces): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['code' => ['nullable', 'string', 'max:20'], 'code_secours' => ['nullable', 'string', 'max:20']]);

        $cle = 'totp:'.$user->id;
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            throw ValidationException::withMessages(['code' => 'Trop d\'essais. Réessayez dans une minute.']);
        }
        $ok = filled($request->input('code'))
            ? $acces->verifierTotp($user, $request->input('code'))
            : (filled($request->input('code_secours')) && $acces->utiliserCodeSecours($user, $request->input('code_secours')));
        if (! $ok) {
            RateLimiter::hit($cle, 60);
            throw ValidationException::withMessages(['code' => 'Code incorrect. Saisissez le code affiché maintenant par votre application, ou un code de secours.']);
        }
        RateLimiter::clear($cle);

        $request->session()->regenerate();
        $request->session()->put('totp_verifie', $user->id);

        return redirect()->intended(route('gestion.accueil'));
    }

    public function activer(Request $request, AccesService $acces): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->totpActive(), 403);
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $secret = $request->session()->get('totp_secret_temp');
        abort_unless($secret, 419);

        $codes = $acces->activerTotp($user, $secret, $request->input('code'));
        $request->session()->forget('totp_secret_temp');
        $request->session()->regenerate();
        $request->session()->put('totp_verifie', $user->id);

        return redirect()->route('totp.codes')->with('codes_secours', $codes);
    }

    public function codes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->get('codes_secours');

        return $codes ? view('auth.codes-secours', ['codes' => $codes]) : redirect()->route('gestion.accueil');
    }
}
