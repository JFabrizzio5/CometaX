<?php

namespace Tests\Feature;

use App\Mail\CorreoCometax;
use App\Models\Client;
use App\Models\Consultant;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\TermsVersion;
use App\Services\Firma\Bitacora;
use App\Services\Firma\Contratacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Regresiones de la revisión de seguridad del módulo de contratación (dic-2026). */
class SeguridadContratacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
    }

    public function test_un_nombre_con_enlaces_no_produce_enlaces_en_el_correo(): void
    {
        $this->post(route('account-request.store'), [
            'name' => '<a href=https://phish.test>Confirma</a> [Paga aquí](https://evil.test)', 'email' => 'victima@ejemplo.mx',
            'interest' => 'Un proyecto o servicio extra', 'message' => '[clic](https://evil.test) por favor', 'privacy' => 1,
        ])->assertRedirect();

        Mail::assertSent(CorreoCometax::class, 2);
        foreach (Mail::sent(CorreoCometax::class) as $m) {
            $this->assertDoesNotMatchRegularExpression('#href="https://(phish|evil)\.test#', $m->render());
        }
    }

    public function test_la_solicitud_no_revela_si_el_correo_ya_es_cliente(): void
    {
        Client::create(['name' => 'Acme', 'slug' => 'acme'])->users()->create(['name' => 'Ana', 'email' => 'ana@acme.mx', 'password' => 'x', 'role' => 'admin']);

        $r = $this->post(route('account-request.store'), [
            'name' => 'Ana', 'email' => 'ana@acme.mx', 'interest' => 'Un proyecto o servicio extra', 'message' => 'Quiero algo nuevo.', 'privacy' => 1,
        ]);
        $r->assertRedirect(route('account-request.create'))->assertSessionHas('enviada')->assertSessionHasNoErrors();
        Mail::assertNothingSent();
        $this->assertSame(0, Lead::count());
    }

    public function test_solo_el_admin_acepta_terminos_y_solo_la_version_vigente(): void
    {
        Storage::disk('local')->put('t.pdf', 'x');
        $vieja = TermsVersion::create(['version' => '1.0', 'title' => 'T', 'file_path' => 't.pdf', 'sha256' => str_repeat('a', 64), 'effective_at' => '2026-01-01', 'published_at' => now()->subDay()]);
        $actual = TermsVersion::create(['version' => '1.1', 'title' => 'T', 'file_path' => 't.pdf', 'sha256' => str_repeat('b', 64), 'effective_at' => '2026-12-01', 'published_at' => now()]);
        $client = Client::create(['name' => 'Acme', 'slug' => 'acme']);
        $miembro = $client->users()->create(['name' => 'M', 'email' => 'm@acme.mx', 'password' => 'x', 'role' => 'member', 'email_verified_at' => now()]);
        $admin = $client->users()->create(['name' => 'A', 'email' => 'a@acme.mx', 'password' => 'x', 'role' => 'admin', 'email_verified_at' => now()]);

        $this->actingAs($miembro, 'web')->post(route('client.terms.accept', $actual), ['acepto' => 1])->assertSessionHasErrors('acepto');
        $this->actingAs($admin, 'web')->post(route('client.terms.accept', $vieja), ['acepto' => 1])->assertForbidden();
        $this->actingAs($admin, 'web')->post(route('client.terms.accept', $actual), ['acepto' => 1])->assertRedirect();
        $this->assertDatabaseCount('terms_acceptances', 1);
    }

    public function test_ver_como_cliente_no_escribe_en_la_bitacora_del_cliente(): void
    {
        $staff = Consultant::create(['name' => 'J', 'email' => 'j@cometax.click', 'password' => 'x', 'role' => 'super_admin']);
        $client = Client::create(['name' => 'Acme', 'slug' => 'acme']);
        $client->users()->create(['name' => 'A', 'email' => 'a@acme.mx', 'password' => 'x', 'role' => 'admin', 'email_verified_at' => now()]);
        $c = Contract::create(['client_id' => $client->id, 'folio' => 'FP-2026-0001', 'title' => 'Ficha', 'kind' => 'ficha_proyecto', 'status' => 'enviado', 'sent_at' => now()]);

        $this->actingAs($staff, 'consultant')->post(route('admin.clients.impersonate', $client));
        $this->get(route('client.contracts.show', $c))->assertOk();

        $this->assertNull($c->fresh()->viewed_at);
        $this->assertSame(0, $c->events()->where('event', 'abierto_por_cliente')->count());
    }

    public function test_pedir_codigos_nuevos_no_reinicia_el_tope_diario_de_fallos(): void
    {
        $client = Client::create(['name' => 'Acme', 'slug' => 'acme']);
        $user = $client->users()->create(['name' => 'A', 'email' => 'a@acme.mx', 'password' => 'x', 'role' => 'admin', 'email_verified_at' => now()]);
        $c = Contract::create(['client_id' => $client->id, 'folio' => 'FP-2026-0002', 'title' => 'Ficha', 'kind' => 'ficha_proyecto', 'status' => 'enviado', 'sent_at' => now()]);
        for ($i = 0; $i < 10; $i++) {
            app(Bitacora::class)->registrar($c, 'codigo_incorrecto', $user);
        }
        $c->update(['otp_hash' => bcrypt('123456'), 'otp_expires_at' => now()->addMinutes(10), 'otp_attempts' => 0]);

        try {
            app(Contratacion::class)->firmar($c, $user, '123456', ['metodo' => 'trazo', 'png' => 'x'], [], 'c', request());
            $this->fail('Debió bloquear');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Demasiados códigos equivocados', $e->errors()['codigo'][0]);
        }
    }
}
