<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mientras el equipo ve el portal «como cliente» no puede firmar, aceptar
 * términos ni hacer nada que valga como consentimiento del cliente: una firma
 * hecha por CometaX en nombre del cliente anularía todo el valor probatorio.
 */
class BloquearVistaComoCliente
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->has('impersonator_consultant_id')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Estás viendo el portal como cliente: esta acción solo la puede hacer el cliente.'], 403);
            }

            return back()->withErrors(['vista' => 'Estás viendo el portal como cliente: firmar o aceptar solo lo puede hacer el cliente desde su cuenta.']);
        }

        return $next($request);
    }
}
