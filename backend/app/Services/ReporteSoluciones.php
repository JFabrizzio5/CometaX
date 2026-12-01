<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Contract;
use App\Models\Incident;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\ProjectActivity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reporte de soluciones para el cliente: qué problemas se resolvieron, qué se
 * entregó y qué sigue en un periodo. A propósito no lleva horas: el cliente
 * paga por resultados, no por tiempo (el registro de horas es control interno).
 */
class ReporteSoluciones
{
    public const SECCIONES = [
        'resueltos' => 'Problemas resueltos',
        'entregas' => 'Entregas y etapas terminadas',
        'acuerdos' => 'Fichas y órdenes firmadas',
        'avances' => 'Avances registrados',
        'proyectos' => 'Estado de cada proyecto',
        'en_curso' => 'En curso y lo que sigue',
    ];

    private const PRIORIDAD = ['baja' => 'Baja', 'media' => 'Media', 'urgente' => 'Urgente'];

    private const ESTADO_INCIDENCIA = ['nuevo' => 'Recibido', 'revision' => 'En revisión', 'progreso' => 'En progreso', 'resuelto' => 'Resuelto'];

    /**
     * @param  array<int, string>  $secciones
     * @return array<string, mixed>
     */
    public function construir(Client $client, Carbon $desde, Carbon $hasta, array $secciones, ?Project $project = null): array
    {
        $desde = $desde->copy()->startOfDay();
        $hasta = $hasta->copy()->endOfDay();
        $proyectos = $project ? collect([$project]) : $client->projects()->orderBy('name')->get();
        $ids = $proyectos->pluck('id');

        $resueltos = Incident::whereIn('project_id', $ids)->where('status', 'resuelto')
            ->whereBetween('resolved_at', [$desde, $hasta])->with('project')->orderBy('resolved_at')->get();

        $entregas = Milestone::whereIn('project_id', $ids)->where('status', 'done')
            ->whereBetween('completed_at', [$desde, $hasta])->with('project')->orderBy('completed_at')->get();

        $acuerdos = Contract::where('client_id', $client->id)->whereIn('kind', ['ficha_proyecto', 'orden_servicio'])
            ->where('status', 'vigente')->whereBetween('accepted_at', [$desde, $hasta])
            ->when($project, fn ($q) => $q->where(fn ($w) => $w->where('project_id', $project->id)->orWhereNull('project_id')))
            ->orderBy('accepted_at')->get();

        $avances = ProjectActivity::whereIn('project_id', $ids)->whereBetween('occurred_at', [$desde, $hasta])
            ->with('project')->orderBy('occurred_at')->get();

        $abiertas = Incident::whereIn('project_id', $ids)->where('status', '!=', 'resuelto')->with('project')->orderBy('created_at')->get();
        $siguientes = Milestone::whereIn('project_id', $ids)->whereIn('status', ['in_progress', 'pending'])
            ->with('project')->orderByRaw('due_on is null')->orderBy('due_on')->limit(12)->get();

        $dias = $resueltos->map(fn (Incident $i) => max(0, $i->created_at->diffInDays($i->resolved_at)));

        return [
            'client' => $client,
            'project' => $project,
            'desde' => $desde,
            'hasta' => $hasta,
            'secciones' => array_values(array_intersect(array_keys(self::SECCIONES), $secciones)),
            'resueltos' => $resueltos,
            'entregas' => $entregas,
            'acuerdos' => $acuerdos,
            'avances' => $avances,
            'proyectos' => $proyectos,
            'abiertas' => $abiertas,
            'siguientes' => $siguientes,
            'resumen' => [
                'resueltos' => $resueltos->count(),
                'urgentes' => $resueltos->where('priority', 'urgente')->count(),
                'dias_promedio' => $dias->isEmpty() ? null : round($dias->avg(), 1),
                'entregas' => $entregas->count(),
                'acuerdos' => $acuerdos->count(),
                'abiertas' => $abiertas->count(),
            ],
            // Lo que conviene completar antes de mandarlo.
            'avisos' => [
                'sin_solucion' => $resueltos->filter(fn ($i) => blank($i->resolution))->values(),
            ],
        ];
    }

    public function periodoLegible(array $d): string
    {
        return $d['desde']->format('d/m/Y').' al '.$d['hasta']->format('d/m/Y');
    }

    public function nombreArchivo(array $d): string
    {
        return 'CometaX-Reporte-de-soluciones-'.str($d['client']->name)->slug().'-'.$d['desde']->format('Y-m-d').'-'.$d['hasta']->format('Y-m-d').'.pdf';
    }

    public function pdf(array $d, ?string $mensaje = null): string
    {
        $pdf = new \TCPDF('P', 'pt', 'LETTER', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetCreator('CometaX · cometax.click');
        $pdf->SetAuthor('CometaX');
        $pdf->SetTitle('Reporte de soluciones · '.$d['client']->name);
        $pdf->SetMargins(45, 45, 45);
        $pdf->SetAutoPageBreak(true, 55);
        $pdf->setFontSubsetting(true);
        $pdf->AddPage();
        $pdf->SetFont('dejavusans', '', 9);

        $e = fn ($v) => e((string) $v);
        $r = $d['resumen'];
        $sec = fn (string $k) => in_array($k, $d['secciones'], true);
        $th = 'style="color:#666;font-size:7.5pt;border-bottom:1px solid #ddd;"';
        $td = 'style="font-size:8.5pt;border-bottom:1px solid #eee;"';

        $html = '<table cellpadding="0"><tr><td width="60%"><span style="font-size:17pt;font-weight:bold;letter-spacing:2px;">COMETAX</span><br><span style="font-size:8pt;color:#777;">cometax.click</span></td>'
            .'<td width="40%" align="right" style="font-size:8pt;color:#777;">Generado el '.now('America/Mexico_City')->format('d/m/Y').'</td></tr></table>'
            .'<hr style="color:#ccc;"><h1 style="font-size:18pt;">Reporte de soluciones</h1>'
            .'<p style="font-size:10pt;color:#333;"><b>'.$e($d['client']->name).'</b>'.($d['project'] ? ' · '.$e($d['project']->name) : '').'<br>Periodo: '.$this->periodoLegible($d).'</p>';

        if ($mensaje) {
            $html .= '<p style="font-size:9.5pt;background-color:#f6f3ff;">'.nl2br($e($mensaje)).'</p>';
        }

        // Resumen en cifras (sin horas).
        $cifras = [
            [$r['resueltos'], 'problemas resueltos'],
            [$r['entregas'], 'entregas terminadas'],
            [$r['dias_promedio'] !== null ? $r['dias_promedio'] : '—', 'días promedio en resolver'],
            [$r['abiertas'], 'pendientes en curso'],
        ];
        $html .= '<table cellpadding="8"><tr>';
        foreach ($cifras as [$n, $t]) {
            $html .= '<td width="25%" align="center" style="background-color:#f4f4f5;"><span style="font-size:18pt;font-weight:bold;color:#5b21b6;">'.$e($n).'</span><br><span style="font-size:7.5pt;color:#555;">'.$e($t).'</span></td>';
        }
        $html .= '</tr></table>';

        if ($sec('resueltos')) {
            $html .= '<h3>'.self::SECCIONES['resueltos'].'</h3>';
            $html .= $d['resueltos']->isEmpty() ? '<p style="color:#777;">No hubo problemas reportados que resolver en este periodo.</p>'
                : '<table cellpadding="4"><tr><td width="13%" '.$th.'>Ticket</td><td width="30%" '.$th.'>Qué pasaba</td><td width="37%" '.$th.'>Qué hicimos</td><td width="20%" '.$th.'>Reportado → resuelto</td></tr>'
                .$d['resueltos']->map(fn (Incident $i) => '<tr><td '.$td.'>'.$e($i->ticket_code).'<br><span style="color:#777;font-size:7pt;">'.$e(self::PRIORIDAD[$i->priority] ?? $i->priority).'</span></td>'
                    .'<td '.$td.'>'.$e($i->title).(! $d['project'] ? '<br><span style="color:#777;font-size:7pt;">'.$e($i->project?->name).'</span>' : '').'</td>'
                    .'<td '.$td.'>'.($i->resolution ? nl2br($e($i->resolution)) : '<span style="color:#999;">Resuelto.</span>').'</td>'
                    .'<td '.$td.'>'.$i->created_at->format('d/m').' → '.$i->resolved_at->format('d/m').'</td></tr>')->implode('').'</table>';
        }

        if ($sec('entregas')) {
            $html .= '<h3>'.self::SECCIONES['entregas'].'</h3>';
            $html .= $d['entregas']->isEmpty() ? '<p style="color:#777;">Sin entregas cerradas en este periodo.</p>'
                : '<table cellpadding="4"><tr><td width="15%" '.$th.'>Fecha</td><td width="60%" '.$th.'>Entrega</td><td width="25%" '.$th.'>Proyecto</td></tr>'
                .$d['entregas']->map(fn (Milestone $m) => '<tr><td '.$td.'>'.$m->completed_at->format('d/m/Y').'</td><td '.$td.'><b>'.$e($m->label).'</b>'
                    .($m->description ? '<br>'.nl2br($e($m->description)) : '').'</td><td '.$td.'>'.$e($m->project?->name).($m->phase ? '<br><span style="color:#777;font-size:7pt;">'.$e($m->phase).'</span>' : '').'</td></tr>')->implode('').'</table>';
        }

        if ($sec('acuerdos') && $d['acuerdos']->isNotEmpty()) {
            $html .= '<h3>'.self::SECCIONES['acuerdos'].'</h3><table cellpadding="4">'
                .$d['acuerdos']->map(fn (Contract $c) => '<tr><td width="20%" '.$td.'>'.$e($c->folio).'</td><td width="60%" '.$td.'>'.$e($c->title).'</td><td width="20%" '.$td.'>'.$c->accepted_at->format('d/m/Y').'</td></tr>')->implode('').'</table>';
        }

        if ($sec('avances') && $d['avances']->isNotEmpty()) {
            $html .= '<h3>'.self::SECCIONES['avances'].'</h3><table cellpadding="3">'
                .$d['avances']->map(fn (ProjectActivity $a) => '<tr><td width="15%" '.$td.'>'.$a->occurred_at?->format('d/m/Y').'</td><td width="85%" '.$td.'>'.$e($a->description ?: $a->action).(! $d['project'] ? ' <span style="color:#777;font-size:7pt;">· '.$e($a->project?->name).'</span>' : '').'</td></tr>')->implode('').'</table>';
        }

        if ($sec('proyectos') && $d['proyectos']->isNotEmpty()) {
            $estado = ['activo' => 'En curso', 'en_revision' => 'En revisión', 'finalizado' => 'Terminado'];
            $html .= '<h3>'.self::SECCIONES['proyectos'].'</h3><table cellpadding="4"><tr><td width="45%" '.$th.'>Proyecto</td><td width="20%" '.$th.'>Estado</td><td width="15%" '.$th.'>Avance</td><td width="20%" '.$th.'>Entrega estimada</td></tr>'
                .$d['proyectos']->map(fn (Project $p) => '<tr><td '.$td.'>'.$e($p->name).'</td><td '.$td.'>'.$e($estado[$p->status] ?? $p->status).'</td><td '.$td.'>'.(int) $p->progress_percent.' %</td><td '.$td.'>'.($p->estimated_delivery?->format('d/m/Y') ?? '—').'</td></tr>')->implode('').'</table>';
        }

        if ($sec('en_curso')) {
            $html .= '<h3>'.self::SECCIONES['en_curso'].'</h3>';
            if ($d['abiertas']->isEmpty() && $d['siguientes']->isEmpty()) {
                $html .= '<p style="color:#777;">No hay pendientes abiertos.</p>';
            }
            if ($d['abiertas']->isNotEmpty()) {
                $html .= '<p style="font-size:8.5pt;color:#555;">Problemas reportados que seguimos atendiendo:</p><table cellpadding="3">'
                    .$d['abiertas']->map(fn (Incident $i) => '<tr><td width="13%" '.$td.'>'.$e($i->ticket_code).'</td><td width="62%" '.$td.'>'.$e($i->title).'</td><td width="25%" '.$td.'>'.$e(self::ESTADO_INCIDENCIA[$i->status] ?? $i->status).' · desde '.$i->created_at->format('d/m').'</td></tr>')->implode('').'</table>';
            }
            if ($d['siguientes']->isNotEmpty()) {
                $html .= '<p style="font-size:8.5pt;color:#555;">Próximas entregas:</p><table cellpadding="3">'
                    .$d['siguientes']->map(fn (Milestone $m) => '<tr><td width="75%" '.$td.'>'.$e($m->label).(! $d['project'] ? ' <span style="color:#777;font-size:7pt;">· '.$e($m->project?->name).'</span>' : '').'</td><td width="25%" '.$td.'>'.($m->status === 'in_progress' ? 'En curso' : 'Por iniciar').($m->due_on ? ' · '.$m->due_on->format('d/m') : '').'</td></tr>')->implode('').'</table>';
            }
        }

        $html .= '<p style="font-size:7.5pt;color:#777;">¿Dudas sobre este reporte? Respóndenos en tu portal (Mensajes) o a '.$e(config('cometax.buzon')).'. Atendemos '.$e(config('cometax.horario')).'.</p>';

        $pdf->writeHTML($html, true, false, true, false, '');

        $total = $pdf->getNumPages();
        for ($i = 1; $i <= $total; $i++) {
            $pdf->setPage($i);
            $pdf->SetAutoPageBreak(false, 0);
            $pdf->SetFont('dejavusans', '', 6.5);
            $pdf->SetTextColor(120, 120, 120);
            $pdf->Text(45, $pdf->getPageHeight() - 25, 'CometaX · Reporte de soluciones · '.$d['client']->name.' · '.$this->periodoLegible($d).' · Hoja '.$i.' de '.$total);
        }

        return $pdf->Output('', 'S');
    }

    /** Correos que reciben el reporte (los mismos del resto de avisos del contrato). */
    public function destinatarios(Client $client): Collection
    {
        return collect(app(Correos::class)->correosCliente($client));
    }
}
