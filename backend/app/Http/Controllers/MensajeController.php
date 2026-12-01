<?php

namespace App\Http\Controllers;

use App\Services\Correos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Bandeja del cliente: conversación con CometaX. Cada mensaje también va por correo. */
class MensajeController extends Controller
{
    public function index(): View
    {
        $client = auth()->user()->client;

        // Al abrir la bandeja, lo de CometaX queda leído (sin contar la vista del staff).
        if (! session()->has('impersonator_consultant_id')) {
            $client->messages()->where('sender', 'cometax')->whereNull('read_at')->update(['read_at' => now()]);
        }

        return view('client.messages', [
            'messages' => $client->messages()->with('consultant', 'user')->oldest()->get(),
        ]);
    }

    public function store(Request $request, Correos $correos): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
        ], ['body.required' => 'Escribe tu mensaje.']);

        $impersonador = session('impersonator_consultant_id');
        $m = auth()->user()->client->messages()->create([
            ...$data,
            // Si escribe alguien del equipo desde la vista de cliente, se registra como CometaX.
            'sender' => $impersonador ? 'cometax' : 'cliente',
            'user_id' => $impersonador ? null : auth()->id(),
            'consultant_id' => $impersonador,
        ]);
        if ($correos->mensaje($m->load('client', 'user', 'consultant'))) {
            $m->update(['emailed_at' => now()]);
        }

        return redirect()->route('client.messages')->with('status', 'Mensaje enviado. También le llegó por correo a CometaX.');
    }
}
