<?php

namespace App\Http\Controllers;

use App\Models\ProjectRequest;
use App\Services\Correos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Petición formal de un proyecto, módulo, cambio o servicio extra. CometaX la
 * contesta con una ficha de proyecto o una orden de servicio que el cliente
 * firma igual que el contrato; sin esa firma no empieza ningún trabajo.
 */
class PeticionProyectoController extends Controller
{
    public function index(): View
    {
        $client = auth()->user()->client;

        return view('client.requests', [
            'requests' => $client->projectRequests()->with('contract', 'project')->latest()->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('client.request-create', [
            'projects' => auth()->user()->client->projects()->orderBy('name')->get(),
            'kind' => array_key_exists((string) $request->query('tipo'), ProjectRequest::KINDS) ? $request->query('tipo') : 'proyecto',
        ]);
    }

    public function store(Request $request, Correos $correos): RedirectResponse
    {
        $client = auth()->user()->client;
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(ProjectRequest::KINDS))],
            'project_id' => ['nullable', Rule::exists('projects', 'id')->where('client_id', $client->id)],
            'title' => ['required', 'string', 'max:150'],
            'objective' => ['required', 'string', 'max:1500'],
            'description' => ['nullable', 'string', 'max:4000'],
            'deliverables' => ['nullable', 'string', 'max:3000'],
            'wanted_by' => ['nullable', 'date', 'after:today'],
            'budget' => ['nullable', 'string', 'max:100'],
            'priority' => ['required', Rule::in(['normal', 'alta', 'urgente'])],
        ], [
            'title.required' => 'Ponle un nombre corto a tu petición.',
            'objective.required' => 'Cuéntanos qué debe lograr.',
        ]);

        $r = $client->projectRequests()->create([...$data, 'user_id' => auth()->id(), 'status' => 'enviada', 'ip' => $request->ip()]);
        $correos->peticionProyectoRecibida($r->load('client', 'user'));

        return redirect()->route('client.requests.index')
            ->with('status', "Petición #{$r->id} enviada. Te contestamos por correo con la ficha para firmar.");
    }
}
