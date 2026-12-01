<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\User;
use App\Services\Correos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Formulario público para pedir una cuenta. CometaX la aprueba a mano. */
class SolicitudCuentaController extends Controller
{
    public const INTERESES = [
        'Plan mensual (Essential, Growth o Enterprise)',
        'Un proyecto o servicio extra',
        'Diagnóstico / todavía no sé',
    ];

    public function create(): View
    {
        return view('auth.request-account', ['intereses' => self::INTERESES]);
    }

    public function store(Request $request, Correos $correos): RedirectResponse
    {
        // Trampa para bots: campo oculto que una persona deja vacío.
        if (filled($request->input('sitio_web'))) {
            return redirect()->route('account-request.create')->with('enviada', true);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:200'],
            'phone' => ['nullable', 'string', 'max:30'],
            'interest' => ['required', Rule::in(self::INTERESES)],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'privacy' => ['accepted'],
        ], [
            'privacy.accepted' => 'Necesitamos tu autorización para usar tus datos y contestarte.',
            'message.required' => 'Cuéntanos en dos líneas qué necesitas.',
        ]);

        // Misma respuesta exista o no la cuenta (no revela quién es cliente) y tope global de
        // solicitudes por hora, para que el formulario no sirva para mandar correos a terceros.
        $yaTieneCuenta = User::where('email', $data['email'])->exists();
        $pendiente = Lead::where('email', $data['email'])->where('source', 'solicitud_cuenta')->where('status', 'nuevo')->exists();
        $saturado = ! RateLimiter::attempt('solicitudes-de-cuenta', 30, fn () => true, 3600);
        if (! $yaTieneCuenta && ! $pendiente && ! $saturado) {
            $lead = Lead::create([
                ...collect($data)->except('privacy')->all(),
                'source' => 'solicitud_cuenta',
                'status' => 'nuevo',
                'privacy_accepted_at' => now(),
                'notes' => 'Aceptó el aviso de privacidad v'.config('cometax.aviso_privacidad.version').'.',
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);
            $correos->solicitudRecibida($lead);
        }

        return redirect()->route('account-request.create')->with('enviada', true);
    }
}
