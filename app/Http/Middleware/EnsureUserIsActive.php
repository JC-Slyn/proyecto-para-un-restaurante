<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Acceso: bloquea las cuentas inactivas antes de continuar con la solicitud.
     */
    public function handle(Request $request, Closure $next): Response|RedirectResponse
    {
        if ($request->user() && (!$request->user()->estado || !$request->user()->role?->estado)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors([
                    'correo' => 'Tu cuenta o rol se encuentra inactivo.',
                ]);
        }

        return $next($request);
    }
}
