<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Project;
use App\Models\SolutionReport;
use App\Services\Correos;
use App\Services\ReporteSoluciones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reporte de soluciones de un cliente: se arma por periodo, se revisa en
 * pantalla (vista previa del PDF, a quién le llega y qué falta completar) y
 * se envía. Lo enviado queda guardado y el cliente lo ve en su portal.
 */
class ReporteSolucionesController extends Controller
{
    public function __construct(private ReporteSoluciones $reporte) {}

    public function index(Request $request, Client $client): View
    {
        $f = $this->filtros($request, $client);
        $datos = $this->reporte->construir($client, $f['desde'], $f['hasta'], $f['secciones'], $f['project']);

        return view('admin.reports.index', [
            'client' => $client,
            'f' => $f,
            'datos' => $datos,
            'destinatarios' => $this->reporte->destinatarios($client),
            'enviados' => $client->solutionReports()->with('sender')->latest()->get(),
            'secciones' => ReporteSoluciones::SECCIONES,
        ]);
    }

    public function preview(Request $request, Client $client): Response
    {
        $f = $this->filtros($request, $client);
        $datos = $this->reporte->construir($client, $f['desde'], $f['hasta'], $f['secciones'], $f['project']);

        return response($this->reporte->pdf($datos, $request->query('mensaje')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$this->reporte->nombreArchivo($datos).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function send(Request $request, Client $client, Correos $correos): RedirectResponse
    {
        $request->validate(['mensaje' => ['nullable', 'string', 'max:1500'], 'confirmo' => ['accepted']],
            ['confirmo.accepted' => 'Confirma que revisaste la vista previa y a quién le llega.']);
        $f = $this->filtros($request, $client);
        $datos = $this->reporte->construir($client, $f['desde'], $f['hasta'], $f['secciones'], $f['project']);
        $pdf = $this->reporte->pdf($datos, $request->input('mensaje'));
        $para = $this->reporte->destinatarios($client)->all();

        if ($para === []) {
            return back()->withErrors(['destinatarios' => 'El cliente no tiene correo: agrega un usuario o el correo de contacto.']);
        }

        $path = 'reportes/'.$client->id.'/'.now()->format('YmdHis').'-'.$this->reporte->nombreArchivo($datos);
        Storage::disk('local')->put($path, $pdf);

        $r = $client->solutionReports()->create([
            'project_id' => $f['project']?->id,
            'period_from' => $f['desde']->toDateString(),
            'period_to' => $f['hasta']->toDateString(),
            'sections' => $datos['secciones'],
            'summary' => $datos['resumen'],
            'message' => $request->input('mensaje'),
            'pdf_path' => $path,
            'sha256' => hash('sha256', $pdf),
            'recipients' => $para,
            'sent_by' => auth('consultant')->id(),
        ]);

        if ($correos->reporteSoluciones($r, $pdf, $this->reporte->periodoLegible($datos), $this->reporte->nombreArchivo($datos))) {
            $r->update(['sent_at' => now()]);

            return back()->with('status', 'Reporte enviado a '.implode(', ', $para).'. También quedó en su portal.');
        }

        return back()->withErrors(['correo' => 'El reporte quedó guardado en su portal, pero el correo no salió. Revisa la configuración de correo.']);
    }

    public function download(Client $client, SolutionReport $report): Response
    {
        abort_unless($report->client_id === $client->id, 404);

        return Storage::disk('local')->response($report->pdf_path, basename($report->pdf_path));
    }

    /** @return array{desde: Carbon, hasta: Carbon, secciones: array<int, string>, project: ?Project} */
    private function filtros(Request $request, Client $client): array
    {
        $data = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'secciones' => ['nullable', 'array'],
            'secciones.*' => [Rule::in(array_keys(ReporteSoluciones::SECCIONES))],
            'project_id' => ['nullable', Rule::exists('projects', 'id')->where('client_id', $client->id)],
        ]);

        // Por defecto, el mes anterior completo y todas las secciones.
        $mesPasado = now()->subMonthNoOverflow();

        return [
            'desde' => isset($data['desde']) ? Carbon::parse($data['desde']) : $mesPasado->copy()->startOfMonth(),
            'hasta' => isset($data['hasta']) ? Carbon::parse($data['hasta']) : $mesPasado->copy()->endOfMonth(),
            'secciones' => $request->has('desde') ? ($data['secciones'] ?? []) : array_keys(ReporteSoluciones::SECCIONES),
            'project' => isset($data['project_id']) ? Project::find($data['project_id']) : null,
        ];
    }
}
