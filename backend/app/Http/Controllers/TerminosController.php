<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\TermsVersion;
use App\Services\Correos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class TerminosController extends Controller
{
    public function show(): View
    {
        $client = auth()->user()->client;
        $actual = TermsVersion::current();

        return view('client.terms', [
            'actual' => $actual,
            'aceptacion' => $actual?->acceptedBy($client),
            'historial' => $client->termsAcceptances()->with('termsVersion', 'user')->latest('accepted_at')->get(),
            'modalidad' => Contract::where('client_id', $client->id)->where('kind', 'contrato')->where('status', 'vigente')->latest()->first()?->dato('modalidad'),
        ]);
    }

    public function pdf(TermsVersion $version): Response
    {
        abort_unless($version->published_at, 404);

        return Storage::disk('local')->response($version->file_path, "CometaX-Terminos-v{$version->version}.pdf");
    }

    public function accept(Request $request, TermsVersion $version, Correos $correos): RedirectResponse
    {
        abort_unless($version->published_at, 404);
        abort_unless($version->is(TermsVersion::current()), 403, 'Esa versión ya no es la vigente.');
        if (auth()->user()->role !== 'admin') {
            return back()->withErrors(['acepto' => 'Solo el administrador de la cuenta de tu empresa puede aceptar los términos.']);
        }
        $request->validate(['acepto' => ['accepted']], ['acepto.accepted' => 'Marca la casilla para confirmar que los leíste y los aceptas.']);
        $client = auth()->user()->client;

        if (! $version->acceptedBy($client)) {
            $version->acceptances()->create([
                'client_id' => $client->id,
                'user_id' => auth()->id(),
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'accepted_at' => now(),
            ]);
            $correos->terminosAceptados($version, auth()->user());
        }

        return redirect()->route('client.terms')->with('status', "Registramos tu «Acepto» de los Términos v{$version->version}. Te llegó la confirmación por correo.");
    }
}
