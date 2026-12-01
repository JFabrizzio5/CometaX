<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ProjectRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PeticionProyectoAdminController extends Controller
{
    public function index(Request $request): View
    {
        $estado = $request->query('estado', 'abiertas');

        return view('admin.project-requests.index', [
            'requests' => ProjectRequest::with('client', 'contract', 'user')
                ->when($estado === 'abiertas', fn ($q) => $q->whereIn('status', ['enviada', 'en_revision', 'cotizada']))
                ->when(! in_array($estado, ['abiertas', 'todas'], true), fn ($q) => $q->where('status', $estado))
                ->latest()->paginate(30)->withQueryString(),
            'estado' => $estado,
        ]);
    }

    public function show(ProjectRequest $projectRequest): View
    {
        $contratoVigente = Contract::where('client_id', $projectRequest->client_id)->where('kind', 'contrato')
            ->whereIn('status', ['vigente', 'firmado'])->latest()->first();

        return view('admin.project-requests.show', [
            'r' => $projectRequest->load('client', 'user', 'project', 'contract'),
            'contratoVigente' => $contratoVigente,
        ]);
    }

    public function update(Request $request, ProjectRequest $projectRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ProjectRequest::STATUS))],
            'response' => ['nullable', 'string', 'max:2000'],
        ]);
        $projectRequest->update($data);

        return back()->with('status', 'Petición actualizada.');
    }
}
