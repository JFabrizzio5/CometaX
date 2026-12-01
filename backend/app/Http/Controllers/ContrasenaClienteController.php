<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Correos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Crear o cambiar la contraseña del cliente con un enlace firmado que llega por
 * correo. El enlace lleva una huella de la contraseña actual, así que deja de
 * servir en cuanto se usa. Abrirlo también cuenta como verificar el correo.
 */
class ContrasenaClienteController extends Controller
{
    public function forgot(): View
    {
        return view('auth.forgot-password');
    }

    public function send(Request $request, Correos $correos): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', $request->input('email'))->first();
        if ($user) {
            $correos->restablecerContrasena($user);
        }

        // Misma respuesta exista o no la cuenta: no revela qué correos están dados de alta.
        return back()->with('status', 'Si ese correo tiene cuenta, te llegó un enlace para cambiar la contraseña.');
    }

    public function form(Request $request, User $user): View|RedirectResponse
    {
        if (! $this->vigente($request, $user)) {
            return redirect()->route('login')->withErrors(['email' => 'El enlace ya se usó o venció. Pide uno nuevo.']);
        }

        return view('auth.set-password', ['user' => $user, 'action' => $request->fullUrl()]);
    }

    public function save(Request $request, User $user): RedirectResponse
    {
        if (! $this->vigente($request, $user)) {
            return redirect()->route('login')->withErrors(['email' => 'El enlace ya se usó o venció. Pide uno nuevo.']);
        }

        $data = $request->validate(['password' => ['required', 'confirmed', Password::min(8)]]);
        $user->forceFill([
            'password' => $data['password'],
            'email_verified_at' => $user->email_verified_at ?? now(),
            // Invalida los «mantener sesión» de otros equipos (incluida la entrada con Google).
            'remember_token' => Str::random(60),
        ])->save();

        Auth::guard('consultant')->logout();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Listo, ya tienes contraseña. Bienvenido a tu portal.');
    }

    private function vigente(Request $request, User $user): bool
    {
        return hash_equals(substr(hash('sha256', (string) $user->password.$user->email), 0, 16), (string) $request->query('v'));
    }
}
