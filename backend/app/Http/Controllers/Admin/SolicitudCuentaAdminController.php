<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Lead;
use App\Models\User;
use App\Services\Correos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SolicitudCuentaAdminController extends Controller
{
    public function index(Request $request): View
    {
        $estado = $request->query('estado', 'nuevo');

        return view('admin.requests.index', [
            'leads' => Lead::where('source', 'solicitud_cuenta')
                ->when($estado !== 'todas', fn ($q) => $q->where('status', $estado))
                ->with('client', 'reviewer')->latest()->paginate(30)->withQueryString(),
            'estado' => $estado,
            'nuevas' => Lead::where('source', 'solicitud_cuenta')->where('status', 'nuevo')->count(),
        ]);
    }

    public function approve(Request $request, Lead $lead, Correos $correos): RedirectResponse
    {
        abort_unless($lead->status === 'nuevo', 403);
        $data = $request->validate(['client_name' => ['required', 'string', 'max:200']]);

        if (User::where('email', $lead->email)->exists()) {
            return back()->withErrors(['lead' => 'Ese correo ya tiene un usuario.']);
        }

        $user = DB::transaction(function () use ($lead, $data) {
            $client = Client::create([
                'name' => $data['client_name'],
                'slug' => $this->slug($data['client_name']),
                'contact_email' => $lead->email,
                'contact_phone' => $lead->phone,
            ]);
            // Contraseña aleatoria que nadie conoce: el cliente crea la suya con el enlace.
            $user = $client->users()->create([
                'name' => $lead->name, 'email' => $lead->email, 'password' => Str::random(40), 'role' => 'admin',
            ]);
            $lead->update(['status' => 'convertido', 'client_id' => $client->id, 'reviewed_by' => auth('consultant')->id(), 'reviewed_at' => now()]);

            return $user;
        });

        $correos->cuentaAprobada($user);

        return redirect()->route('admin.clients.show', $user->client_id)
            ->with('status', "Cuenta creada y enlace enviado a {$user->email}. Siguiente paso: crea su contrato.");
    }

    public function reject(Request $request, Lead $lead, Correos $correos): RedirectResponse
    {
        $data = $request->validate(['motivo' => ['nullable', 'string', 'max:500'], 'avisar' => ['nullable', 'boolean']]);
        $lead->update(['status' => 'descartado', 'notes' => $data['motivo'] ?? null, 'reviewed_by' => auth('consultant')->id(), 'reviewed_at' => now()]);
        if ($request->boolean('avisar')) {
            $correos->solicitudRechazada($lead, $data['motivo'] ?? null);
        }

        return back()->with('status', 'Solicitud descartada.');
    }

    private function slug(string $name): string
    {
        $base = Str::slug($name) ?: 'cliente';
        $slug = $base;
        for ($i = 2; Client::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
