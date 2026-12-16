<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->active) {
            auth()->logout();

            abort(403, 'Tu usuario se encuentra desactivado. Contacta al administrador.');
        }

        return $next($request);
    }
}
