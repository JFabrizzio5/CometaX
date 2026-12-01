<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientMessage;
use App\Services\Correos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MensajeAdminController extends Controller
{
    public function index(): View
    {
        $ultimos = ClientMessage::selectRaw('client_id, MAX(id) as ultimo_id')->groupBy('client_id')->pluck('ultimo_id');
        $sinLeer = ClientMessage::where('sender', 'cliente')->whereNull('read_at')
            ->selectRaw('client_id, COUNT(*) as n')->groupBy('client_id')->pluck('n', 'client_id');

        return view('admin.messages.index', [
            'conversaciones' => ClientMessage::whereIn('id', $ultimos)->with('client')->latest('id')->get(),
            'sinLeer' => $sinLeer,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Client $client): View
    {
        $client->messages()->where('sender', 'cliente')->whereNull('read_at')->update(['read_at' => now()]);

        return view('admin.messages.show', [
            'client' => $client->load('users'),
            'messages' => $client->messages()->with('consultant', 'user')->oldest()->get(),
        ]);
    }

    public function store(Request $request, Client $client, Correos $correos): RedirectResponse
    {
        $data = $request->validate(['subject' => ['nullable', 'string', 'max:150'], 'body' => ['required', 'string', 'max:5000']]);
        $this->enviar($client, $data, $correos);

        return back()->with('status', 'Mensaje enviado al portal y por correo.');
    }

    /** Un mismo mensaje a varios clientes: se guarda uno por cliente (cada quien ve solo el suyo). */
    public function broadcast(Request $request, Correos $correos): RedirectResponse
    {
        $data = $request->validate([
            'clients' => ['required', 'array', 'min:1'],
            'clients.*' => ['string'],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
        ], ['clients.required' => 'Elige al menos un cliente.']);

        $clientes = in_array('todos', $data['clients'], true) ? Client::all() : Client::whereIn('id', $data['clients'])->get();
        foreach ($clientes as $c) {
            $this->enviar($c, $data, $correos);
        }

        return back()->with('status', "Mensaje enviado a {$clientes->count()} cliente(s).");
    }

    private function enviar(Client $client, array $data, Correos $correos): void
    {
        $m = $client->messages()->create([
            'sender' => 'cometax',
            'consultant_id' => auth('consultant')->id(),
            'subject' => $data['subject'] ?? null,
            'body' => $data['body'],
        ]);
        if ($correos->mensaje($m->load('client', 'consultant'))) {
            $m->update(['emailed_at' => now()]);
        }
    }
}
