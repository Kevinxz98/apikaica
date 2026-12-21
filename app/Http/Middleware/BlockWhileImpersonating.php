<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Acciones que solo puede hacer el propio cliente, nunca un administrador desde su cuenta. */
class BlockWhileImpersonating
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Impersonation::isActive($request->user())) {
            return response()->json(['message' => 'No puedes hacer esto mientras ves la cuenta de un cliente.'], 403);
        }

        return $next($request);
    }
}
