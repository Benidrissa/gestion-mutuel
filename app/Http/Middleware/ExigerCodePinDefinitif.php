<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un code PIN provisoire doit être changé avant toute autre page. */
class ExigerCodePinDefinitif
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->pin_temporary) {
            return redirect()->route('pin.changer');
        }

        return $next($request);
    }
}
