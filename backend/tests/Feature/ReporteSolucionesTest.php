<?php

namespace Tests\Feature;

use App\Mail\CorreoCometax;
use App\Models\Client;
use App\Models\Consultant;
use App\Models\Incident;
use App\Models\Project;
use App\Models\SolutionReport;
use App\Models\User;
use App\Services\ReporteSoluciones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReporteSolucionesTest extends TestCase
{
    use RefreshDatabase;

    private Consultant $staff;

    private Client $client;

    private User $user;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');

        $this->staff = Consultant::create(['name' => 'Joseph', 'email' => 'joseph@cometax.click', 'password' => 'x', 'role' => 'super_admin']);
        $this->client = Client::create(['name' => 'Acme', 'slug' => 'acme']);
        $this->user = $this->client->users()->create(['name' => 'Ana', 'email' => 'ana@acme.mx', 'password' => 'x', 'role' => 'admin', 'email_verified_at' => now()]);
        $this->project = Project::create(['client_id' => $this->client->id, 'name' => 'ERP', 'slug' => 'erp', 'status' => 'activo', 'progress_percent' => 60, 'hours_budgeted' => 100, 'hours_used' => 37]);

        Carbon::setTestNow('2026-11-20 12:00:00');
        Incident::create(['project_id' => $this->project->id, 'title' => 'No timbra facturas', 'priority' => 'urgente', 'status' => 'resuelto',
            'resolved_at' => '2026-11-12 10:00:00', 'resolution' => 'Renovamos el certificado del PAC y agregamos una alerta.']);
        Incident::create(['project_id' => $this->project->id, 'title' => 'Reporte lento', 'priority' => 'media', 'status' => 'resuelto', 'resolved_at' => '2026-11-15 10:00:00']);
        Incident::create(['project_id' => $this->project->id, 'title' => 'Botón desalineado', 'priority' => 'baja', 'status' => 'progreso']);
        Incident::create(['project_id' => $this->project->id, 'title' => 'De octubre', 'priority' => 'baja', 'status' => 'resuelto', 'resolved_at' => '2026-10-02 10:00:00']);
        $this->project->milestones()->create(['label' => 'Módulo de cobranza', 'status' => 'done', 'sort_order' => 1]);
        $this->project->milestones()->create(['label' => 'Portal de proveedores', 'status' => 'in_progress', 'sort_order' => 2, 'due_on' => '2026-12-15']);
        Carbon::setTestNow('2026-12-01 09:00:00');
    }

    public function test_el_hito_guarda_su_fecha_de_entrega_y_la_limpia_si_se_reabre(): void
    {
        $m = $this->project->milestones()->where('label', 'Módulo de cobranza')->first();
        $this->assertSame('2026-11-20', $m->completed_at->toDateString());

        $m->update(['status' => 'in_progress']);
        $this->assertNull($m->fresh()->completed_at);
    }

    public function test_arma_el_periodo_sin_horas_y_avisa_lo_que_falta(): void
    {
        $d = app(ReporteSoluciones::class)->construir($this->client, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'), array_keys(ReporteSoluciones::SECCIONES));

        $this->assertSame(2, $d['resumen']['resueltos']);   // la de octubre no entra
        $this->assertSame(1, $d['resumen']['entregas']);
        $this->assertSame(1, $d['resumen']['abiertas']);
        $this->assertCount(1, $d['avisos']['sin_solucion']);
        $this->assertArrayNotHasKey('horas', $d['resumen']);

        $pdf = app(ReporteSoluciones::class)->pdf($d);
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_pantalla_vista_previa_y_envio(): void
    {
        $this->actingAs($this->staff, 'consultant')
            ->get(route('admin.reports.index', [$this->client, 'desde' => '2026-11-01', 'hasta' => '2026-11-30', 'secciones' => ['resueltos', 'entregas', 'en_curso']]))
            ->assertOk()->assertSee('ana@acme.mx')->assertSee('no dicen qué se hizo');

        $this->actingAs($this->staff, 'consultant')
            ->get(route('admin.reports.preview', [$this->client, 'desde' => '2026-11-01', 'hasta' => '2026-11-30']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        // Sin confirmar no sale.
        $this->actingAs($this->staff, 'consultant')
            ->post(route('admin.reports.send', $this->client), ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'secciones' => ['resueltos']])
            ->assertSessionHasErrors('confirmo');
        Mail::assertNothingSent();

        $this->actingAs($this->staff, 'consultant')
            ->post(route('admin.reports.send', $this->client), ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'secciones' => ['resueltos', 'entregas'], 'confirmo' => 1, 'mensaje' => 'Buen mes.'])
            ->assertSessionHasNoErrors();

        $r = SolutionReport::firstOrFail();
        $this->assertNotNull($r->sent_at);
        $this->assertSame(['ana@acme.mx'], $r->recipients);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($r->pdf_path)), $r->sha256);
        Mail::assertSent(CorreoCometax::class, fn ($m) => $m->hasTo('ana@acme.mx') && str_contains($m->asunto, 'Reporte de soluciones'));

        // El cliente lo ve en su portal; otro cliente no lo puede abrir.
        $this->actingAs($this->user, 'web')->get(route('client.reports'))->assertOk()->assertSee('01/11/2026');
        $this->actingAs($this->user, 'web')->get(route('client.reports.download', $r))->assertOk();
        $otro = Client::create(['name' => 'Otro', 'slug' => 'otro'])->users()->create(['name' => 'O', 'email' => 'o@o.mx', 'password' => 'x', 'role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($otro, 'web')->get(route('client.reports.download', $r))->assertForbidden();
    }

    public function test_la_solucion_se_captura_al_editar_la_incidencia(): void
    {
        $i = Incident::where('title', 'Reporte lento')->first();
        $this->actingAs($this->staff, 'consultant')->put(route('admin.incidents.update', $i), [
            'title' => $i->title, 'priority' => 'media', 'status' => 'resuelto', 'project_id' => $this->project->id,
            'resolution' => 'Agregamos un índice; el reporte baja de 40 a 2 segundos.',
        ])->assertRedirect();

        $this->assertSame('Agregamos un índice; el reporte baja de 40 a 2 segundos.', $i->fresh()->resolution);
    }
}
