<?php

namespace Tests\Feature;

use App\Mail\CorreoCometax;
use App\Models\Client;
use App\Models\ClientMessage;
use App\Models\Consultant;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\Lead;
use App\Models\ProjectRequest;
use App\Models\TermsVersion;
use App\Models\User;
use App\Services\Correos;
use App\Services\Firma\Bitacora;
use App\Services\Firma\SelloCometax;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\Tcpdf\Fpdi;
use Tests\TestCase;

class ContratacionEnLineaTest extends TestCase
{
    use RefreshDatabase;

    private Consultant $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        app(SelloCometax::class)->generar();

        $this->staff = Consultant::create(['name' => 'Joseph', 'email' => 'joseph@cometax.click', 'password' => 'x', 'role' => 'super_admin']);
    }

    // ----------------------------------------------------------------- apoyo

    private function pdfDePrueba(int $hojas = 2): string
    {
        $pdf = new \TCPDF('P', 'pt', 'LETTER');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        for ($i = 1; $i <= $hojas; $i++) {
            $pdf->AddPage();
            $pdf->Text(50, 50, "Contrato de prueba, hoja {$i}");
        }

        return $pdf->Output('', 'S');
    }

    private function firmaPng(): string
    {
        $im = imagecreatetruecolor(900, 300);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        $tinta = imagecolorallocate($im, 20, 40, 140);
        imagesetthickness($im, 6);
        for ($x = 40; $x < 860; $x += 5) {
            imageline($im, $x, (int) (150 + sin($x / 30) * 80), $x + 5, (int) (150 + sin(($x + 5) / 30) * 80), $tinta);
        }
        ob_start();
        imagepng($im);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    private function clienteConAdmin(): array
    {
        $client = Client::create(['name' => 'Acme', 'slug' => 'acme', 'contact_email' => 'legal@acme.mx']);
        $user = $client->users()->create(['name' => 'Ana Pérez', 'email' => 'ana@acme.mx', 'password' => 'x', 'role' => 'admin', 'email_verified_at' => now()]);

        return [$client, $user];
    }

    private function subirPlantilla(bool $conMapa = false): void
    {
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.template'), [
            'name' => 'Contrato', 'version' => '1.0', 'layout' => $conMapa ? 'contrato-v1.0' : '',
            'file' => UploadedFile::fake()->createWithContent('contrato.pdf', $this->pdfDePrueba($conMapa ? 11 : 2)),
        ])->assertSessionHasNoErrors();
    }

    private function datosCliente(): array
    {
        return [
            'cli_tipo' => 'moral', 'cli_nombre' => 'Acme, S.A. de C.V.', 'cli_rfc' => 'ACM010101AB1',
            'cli_domicilio' => 'Reforma 1, CDMX', 'cli_firmante' => 'Ana Pérez', 'cli_cargo' => 'Directora',
            'cli_id_tipo' => 'ine', 'cli_id_numero' => 'abcdef01020304h500', 'cli_correo' => 'legal@acme.mx', 'contrata' => 'plan', 'plan' => 'growth',
            'modalidad' => 'congelado', 'pago' => 'prepago', 'plan_inicio' => '2027-01-01', 'plan_dia_pago' => 1,
            'factura' => 'no', 'portafolio' => 'no', 'priv_nombre' => 'Luis', 'priv_correo' => 'datos@acme.mx', 'sensibles' => 'no',
            'd1_nombre' => 'Luis', 'd1_correo' => 'luis@acme.mx', 'd1_autoriza' => 'T', 'i1_proyecto' => 'Portal', 'i1_objetivo' => 'Que vean sus pedidos',
        ];
    }

    /** Lleva un contrato hasta «firmado» y lo devuelve. */
    private function contratoFirmado(Client $client, User $user, bool $conMapa = false): Contract
    {
        $this->subirPlantilla($conMapa);
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'pago_clabe' => '012180001234567890', 'pago_banco' => 'BBVA · Joseph', 'anexo_f' => 'no'],
        ])->assertSessionHasNoErrors();
        $c = Contract::firstOrFail();

        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $this->datosCliente())->assertSessionHasNoErrors();
        $this->leerDocumento($user, $c);
        $this->actingAs($user, 'web')->postJson(route('client.contracts.code', $c))->assertOk();
        $codigo = $this->codigoEnviado();

        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), [
            'metodo' => 'trazo', 'firma_png' => $this->firmaPng(),
            'identificacion' => [UploadedFile::fake()->image('ine.jpg')],
            'acepto_leer' => 1, 'acepto_firma' => 1, 'codigo' => $codigo,
        ])->assertSessionHasNoErrors();

        return $c->fresh();
    }

    private function leerDocumento(User $user, Contract $c): void
    {
        $this->actingAs($user, 'web')->post(route('client.contracts.doc-read', $c), ['segundos' => 120, 'paginas' => 11, 'lei_documento' => 1])->assertRedirect();
    }

    private function codigoEnviado(): string
    {
        $mail = Mail::sent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'código'))->last();
        preg_match('/(\d{6})/', $mail->asunto, $m);

        return $m[1];
    }

    // ---------------------------------------------------------------- pruebas

    public function test_la_solicitud_de_cuenta_se_aprueba_y_el_cliente_crea_su_contrasena(): void
    {
        $this->post(route('account-request.store'), [
            'name' => 'Ana', 'company' => 'Acme', 'email' => 'ana@acme.mx', 'interest' => 'Un proyecto o servicio extra',
            'message' => 'Necesitamos un sistema de cotizaciones.', 'privacy' => 1,
        ])->assertRedirect(route('account-request.create'));

        $lead = Lead::firstOrFail();
        $this->assertSame('nuevo', $lead->status);
        $this->assertNotNull($lead->privacy_accepted_at);

        $this->actingAs($this->staff, 'consultant')
            ->post(route('admin.requests.approve', $lead), ['client_name' => 'Acme SA'])->assertRedirect();

        $user = User::where('email', 'ana@acme.mx')->firstOrFail();
        $this->assertSame('admin', $user->role);
        $this->assertNull($user->email_verified_at);

        $url = app(Correos::class)->enlaceContrasena($user, 60);
        $this->post($url, ['password' => 'secreta123', 'password_confirmation' => 'secreta123'])->assertRedirect(route('dashboard'));
        $this->assertNotNull($user->fresh()->email_verified_at);

        // El enlace es de un solo uso.
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_el_registro_abierto_ya_no_crea_cuentas(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('Solicita tu cuenta');
        $this->post('/registro', ['name' => 'X', 'email' => 'x@x.mx', 'password' => 'secreta123', 'password_confirmation' => 'secreta123'])
            ->assertStatus(405);
        $this->assertSame(0, User::count());
    }

    public function test_contrato_de_punta_a_punta_con_evidencias_y_verificacion(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $c = $this->contratoFirmado($client, $user);

        $this->assertSame('firmado', $c->status);
        $this->assertSame('trazo', $c->signature_method);
        $this->assertNotNull($c->otp_verified_at);
        $this->assertSame(64, strlen($c->signed_sha256));
        $this->assertEmpty($c->identity_files); // la INE ya no se sube al portal
        $this->assertSame('INE · clave de elector ABCDEF01020304H500', $c->dato('cli_id'));
        $this->assertSame(43000, (int) $c->dato('plan_mensualidad'));
        $this->assertSame('2027-06-30', $c->dato('plan_hasta'));
        $this->assertStringContainsString('1803 y 1834 bis', $c->dato('_consentimiento'));
        $this->assertSame(hash('sha256', Storage::disk('local')->get($c->signed_path)), $c->signed_sha256);
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_starts_with($m->asunto, 'Firmaste '.$c->folio));

        // El PDF firmado va sellado con el certificado de CometaX.
        $this->assertStringContainsString('/ByteRange', Storage::disk('local')->get($c->signed_path));

        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.accept', $c), ['confirmo' => 1, 'ine_recibida' => 1, 'ine_enviada' => 1])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('vigente', $c->status);
        $this->assertNotNull($c->final_sha256);
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'aceptado'));

        $this->assertTrue(app(Bitacora::class)->verificar($c)['ok']);

        // Verificación pública por archivo: el original coincide, uno alterado no.
        $final = Storage::disk('local')->get($c->final_path);
        $this->post(route('verify.check'), ['archivo' => UploadedFile::fake()->createWithContent('a.pdf', $final)])
            ->assertOk()->assertSee('Documento auténtico y sin cambios')->assertSee($c->folio);
        $this->post(route('verify.check'), ['archivo' => UploadedFile::fake()->createWithContent('b.pdf', $final.' ')])
            ->assertOk()->assertSee('no coincide');

        // Por código de hoja.
        $codigo = $c->dato('_codigos_final')[2];
        $this->get(route('verify.show', ['folio' => $c->folio, 'codigo' => $codigo]))->assertSee('auténtica');
        $this->get(route('verify.show', ['folio' => $c->folio, 'codigo' => 'AAAAA-BBBBB']))->assertSee('no corresponde');

        // El cliente descarga su ejemplar final; otro cliente no.
        $this->actingAs($user, 'web')->get(route('client.contracts.download', [$c, 'final']))->assertOk();
        $otro = Client::create(['name' => 'Otro', 'slug' => 'otro'])->users()->create(['name' => 'O', 'email' => 'o@o.mx', 'password' => 'x', 'role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($otro, 'web')->get(route('client.contracts.download', [$c, 'final']))->assertForbidden();
    }

    public function test_con_el_mapa_de_campos_del_contrato_v1_firma_y_se_acepta(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $c = $this->contratoFirmado($client, $user, conMapa: true);
        $this->assertSame('firmado', $c->status);
        $codigos = $c->dato('_codigos_firmado');
        $this->assertGreaterThan(11, count($codigos)); // 11 hojas + constancia
        // Sin hojas en blanco al final: el archivo trae exactamente las hojas que dice su pie.
        $pdf = Storage::disk('local')->get($c->signed_path);
        $this->assertSame(count($codigos), (new Fpdi)->setSourceFile(StreamReader::createByString($pdf)));

        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.accept', $c), ['confirmo' => 1, 'ine_recibida' => 1, 'ine_enviada' => 1])->assertSessionHasNoErrors();
        $this->assertSame('vigente', $c->fresh()->status);
    }

    public function test_no_se_firma_sin_leer_los_terminos_hasta_el_final(): void
    {
        TermsVersion::create(['version' => '1.0', 'title' => 'Términos', 'file_path' => 't.pdf', 'sha256' => str_repeat('a', 64), 'effective_at' => '2026-11-30', 'published_at' => now()]);
        Storage::disk('local')->put('t.pdf', $this->pdfDePrueba(1));
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'pago_clabe' => '012180001234567890', 'pago_banco' => 'BBVA · Joseph', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();
        $this->assertSame('HEGJ050523IS9', $c->dato('p1_rfc'));
        $this->assertSame('SOAA051118T78', $c->dato('p2_rfc'));
        $this->assertNull($c->dato('p1_regimen'));

        // Los términos van primero: sin leerlos no se capturan datos, no se lee el documento ni se firma.
        $this->actingAs($user, 'web')->get(route('client.contracts.show', $c))->assertOk()->assertSee('primer paso')->assertSee('Lo que contratas');
        $this->actingAs($user, 'web')->get(route('client.contracts.show', [$c, 'paso' => 'firmar']))->assertOk()->assertSee('hasta el final')->assertDontSee('Enviarme el código');
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $this->datosCliente())->assertRedirect(route('client.contracts.show', [$c, 'paso' => 'terminos']));
        $this->assertNull($c->fresh()->dato('cli_nombre'));
        $this->actingAs($user, 'web')->post(route('client.contracts.doc-read', $c), ['segundos' => 120, 'paginas' => 11, 'lei_documento' => 1])->assertForbidden();

        $this->actingAs($user, 'web')->postJson(route('client.contracts.code', $c))->assertOk();
        $firma = ['metodo' => 'trazo', 'firma_png' => $this->firmaPng(), 'identificacion' => [UploadedFile::fake()->image('ine.jpg')],
            'acepto_leer' => 1, 'acepto_firma' => 1, 'codigo' => $this->codigoEnviado()];
        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), $firma)->assertRedirect(route('client.contracts.show', [$c, 'paso' => 'terminos']));
        $this->assertSame('enviado', $c->fresh()->status);

        // Sin llegar al final (el lector no manda segundos) no cuenta.
        $this->actingAs($user, 'web')->post(route('client.contracts.terms-read', $c), ['lei_terminos' => 1])->assertSessionHasErrors('segundos');

        // Leídos los términos, sigue capturar sus datos.
        $this->actingAs($user, 'web')->post(route('client.contracts.terms-read', $c), ['segundos' => 95, 'paginas' => 10, 'lei_terminos' => 1])
            ->assertRedirect(route('client.contracts.show', [$c, 'paso' => 'datos']));
        $this->assertSame(95, $c->events()->where('event', 'terminos_leidos')->first()->details['segundos_leyendo']);

        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $this->datosCliente())->assertSessionHasNoErrors();
        // Ir directo a firmar sin leer el documento lo regresa a la revisión.
        $this->actingAs($user, 'web')->get(route('client.contracts.show', [$c, 'paso' => 'firmar']))->assertOk()->assertSee('Léelo completo');
        $this->leerDocumento($user, $c);

        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), $firma)->assertSessionHasNoErrors();
        $this->assertSame('firmado', $c->fresh()->status);
        $this->assertStringContainsString('que leí completos en el portal', $c->fresh()->dato('_consentimiento'));
    }

    public function test_terminos_como_anexo_g_adjuntos_y_anexo_h_automatico(): void
    {
        TermsVersion::create(['version' => '1.0', 'title' => 'Términos', 'file_path' => 't.pdf', 'sha256' => str_repeat('a', 64), 'effective_at' => '2026-11-30', 'published_at' => now()]);
        Storage::disk('local')->put('t.pdf', $this->pdfDePrueba(3));
        $im = imagecreatetruecolor(400, 250);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 200, 210));
        ob_start();
        imagejpeg($im);
        $jpg = ob_get_clean();
        foreach (config('cometax.ine_prestadores') as $ruta) {
            Storage::disk('local')->put($ruta, $jpg);
        }

        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'pago_clabe' => '012180001234567890', 'pago_banco' => 'BBVA · Joseph', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();
        // El correo de envío lleva el documento y los términos vigentes.
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'listo para firmar') && count($m->attachments()) === 2);

        $this->actingAs($user, 'web')->post(route('client.contracts.terms-read', $c), ['segundos' => 60, 'paginas' => 3, 'lei_terminos' => 1]);
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $this->datosCliente());
        $this->leerDocumento($user, $c);
        $this->actingAs($user, 'web')->postJson(route('client.contracts.code', $c));
        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), [
            'metodo' => 'trazo', 'firma_png' => $this->firmaPng(), 'acepto_leer' => 1, 'acepto_firma' => 1, 'codigo' => $this->codigoEnviado(),
        ])->assertSessionHasNoErrors();
        $c->refresh();
        // 2 hojas del contrato + 3 de términos (Anexo G) + constancia.
        $this->assertGreaterThanOrEqual(6, count($c->dato('_codigos_firmado')));

        // Con las INE cargadas ya no se pide la casilla manual: se adjuntan solas.
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.accept', $c), ['confirmo' => 1, 'ine_recibida' => 1])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('vigente', $c->status);
        $ev = $c->events()->where('event', 'ine_de_prestadores_enviada_por_correo')->first();
        $this->assertSame(64, strlen($ev->details['sha256']));
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'aceptado') && count($m->attachments()) === 2);
    }

    public function test_anexo_a_catalogos_congelados_al_enviar(): void
    {
        foreach (config('cometax.anexos_catalogo') as $a) {
            Storage::disk('local')->put($a['ruta'], $this->pdfDePrueba(2));
        }
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'pago_clabe' => '012180001234567890', 'pago_banco' => 'BBVA · Joseph', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();
        $anexos = $c->dato('_anexos');
        $this->assertCount(2, $anexos);
        // Correo de envío: documento + los dos catálogos (sin términos publicados en esta prueba).
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'listo para firmar') && count($m->attachments()) === 3);

        // Un catálogo nuevo no cambia lo que ya se envió.
        $antes = Storage::disk('local')->get($anexos[0]['path']);
        Storage::disk('local')->put(config('cometax.anexos_catalogo.planes.ruta'), $this->pdfDePrueba(5));
        $this->assertSame($antes, Storage::disk('local')->get($anexos[0]['path']));

        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $this->datosCliente());
        $this->leerDocumento($user, $c);
        $this->actingAs($user, 'web')->postJson(route('client.contracts.code', $c));
        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), [
            'metodo' => 'trazo', 'firma_png' => $this->firmaPng(), 'acepto_leer' => 1, 'acepto_firma' => 1, 'codigo' => $this->codigoEnviado(),
        ])->assertSessionHasNoErrors();
        // 2 hojas del contrato + 2 + 2 de catálogos + constancia.
        $this->assertGreaterThanOrEqual(7, count($c->fresh()->dato('_codigos_firmado')));
    }

    public function test_sin_clabe_el_contrato_remite_al_correo_y_se_manda_despues(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla(conMapa: true);
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'anexo_f' => 'no'],
        ])->assertSessionHasNoErrors();
        $c = Contract::firstOrFail();
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $this->datosCliente());
        $this->leerDocumento($user, $c);
        $this->actingAs($user, 'web')->postJson(route('client.contracts.code', $c));
        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), [
            'metodo' => 'trazo', 'firma_png' => $this->firmaPng(), 'acepto_leer' => 1, 'acepto_firma' => 1, 'codigo' => $this->codigoEnviado(),
        ])->assertSessionHasNoErrors();

        // Aceptar mandando la CLABE en el mismo paso: correo aparte y registro en bitácora.
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.accept', $c), [
            'confirmo' => 1, 'ine_recibida' => 1, 'ine_enviada' => 1, 'clabe' => '012180001234567890', 'banco' => 'BBVA · Joseph',
        ])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('vigente', $c->status);
        $this->assertSame('7890', $c->events()->where('event', 'datos_de_pago_notificados')->first()->details['clabe_termina_en']);
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'datos para tus pagos'));

        // Cambiar de cuenta después: otro correo formal.
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.payment', $c), ['clabe' => '0121800012345678', 'banco' => 'X'])->assertSessionHasErrors('clabe');
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.payment', $c), ['clabe' => '012180009999999999', 'banco' => 'Banorte · Joseph'])->assertSessionHas('status');
        $this->assertSame(2, $c->events()->where('event', 'datos_de_pago_notificados')->count());
    }

    public function test_la_cuenta_configurada_de_quien_cobra_se_llena_sola(): void
    {
        config(['cometax.cuentas.jose' => ['clabe' => '000000000000000011', 'banco' => 'Banco Prueba']]);
        [$client] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato',
            'data' => ['cobra' => 'jose', 'metodo' => 'transferencia', 'anexo_f' => 'no'],
        ])->assertSessionHasNoErrors();
        $c = Contract::firstOrFail();
        $this->assertSame('000000000000000011', $c->dato('pago_clabe'));
        $this->assertSame('Banco Prueba · José Ángel Soriano Aguilar', $c->dato('pago_banco'));
    }

    public function test_marcar_ine_recibida_como_paso_y_luego_aceptar(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $c = $this->contratoFirmado($client, $user);
        $this->assertSame('ine', $c->progreso()['siguiente']['clave']);

        $this->actingAs($this->staff, 'consultant')->get(route('admin.contracts.show', $c))->assertSee('Ya recibí su INE por correo');
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.id-received', $c))->assertRedirect();
        $this->assertSame('aceptado', $c->fresh()->progreso()['siguiente']['clave']);
        $this->assertSame('Joseph', $c->events()->where('event', 'ine_del_cliente_recibida_por_correo')->first()->actor_name);

        // Ya no pide la casilla de INE; solo revisar datos (y la de prestadores si no hay INE cargadas).
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.accept', $c), ['confirmo' => 1, 'ine_enviada' => 1])->assertSessionHasNoErrors();
        $this->assertSame('vigente', $c->fresh()->status);
        $this->assertSame(1, $c->events()->where('event', 'ine_del_cliente_recibida_por_correo')->count());
    }

    public function test_ambos_cobran_con_reparto_y_las_dos_cuentas(): void
    {
        config(['cometax.cuentas' => [
            'joseph' => ['clabe' => '000000000000000011', 'banco' => 'Banco A'],
            'jose' => ['clabe' => '000000000000000022', 'banco' => 'Banco B'],
        ]]);
        [$client] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato',
            'data' => ['cobra' => 'ambos', 'reparto' => '60 % Joseph y 40 % José Ángel', 'metodo' => 'transferencia', 'anexo_f' => 'no'],
        ])->assertSessionHasNoErrors();
        $c = Contract::firstOrFail();
        $this->assertSame('000000000000000011 / 000000000000000022', $c->dato('pago_clabe'));
        $this->assertCount(2, $c->dato('_cuentas'));
        $this->assertSame('60 % Joseph y 40 % José Ángel', $c->dato('reparto'));

        // El formulario trae las cuentas para llenar la CLABE al elegir quién cobra.
        $this->actingAs($this->staff, 'consultant')->get(route('admin.contracts.create', ['tipo' => 'contrato']))
            ->assertSee('000000000000000022')->assertSee('Ambos (dividido o a cualquiera de las dos cuentas)');
    }

    public function test_contrato_en_dolares_pacta_la_moneda_en_el_anexo_f(): void
    {
        [$client] = $this->clienteConAdmin();
        $this->subirPlantilla(conMapa: true);
        // En USD la mensualidad es obligatoria (el catálogo es en pesos).
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato',
            'data' => ['moneda' => 'USD', 'contrata' => 'plan', 'cobra' => 'joseph', 'metodo' => 'otro', 'pago_otro' => 'USDT red Tron', 'anexo_f' => 'no'],
        ])->assertSessionHasErrors('data.plan_mensualidad');

        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato',
            'data' => ['moneda' => 'USD', 'contrata' => 'plan', 'plan_mensualidad' => 2500, 'cobra' => 'joseph', 'metodo' => 'otro', 'pago_otro' => 'USDT red Tron', 'anexo_f' => 'no'],
        ])->assertSessionHasNoErrors();
        $c = Contract::firstOrFail();
        $this->assertSame('si', $c->dato('anexo_f'));
        $this->assertStringContainsString('artículo 8 de la Ley Monetaria', $c->dato('condiciones_particulares'));
        $this->assertContains('moneda', $c->dato('_bloqueados'));
    }

    public function test_contactos_y_proyectos_obligatorios_salvo_que_omita(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'efectivo', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();
        $sin = collect($this->datosCliente())->except(['d1_nombre', 'd1_correo', 'd1_autoriza', 'i1_proyecto', 'i1_objetivo'])->all();

        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $sin)
            ->assertSessionHasErrors(['d1_nombre', 'd1_correo', 'd1_autoriza', 'i1_proyecto', 'i1_objetivo']);

        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $sin + ['omitir_anexos' => 1, 'd2_nombre' => 'se descarta'])
            ->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertTrue($c->dato('_omitio_anexos'));
        $this->assertNull($c->dato('d2_nombre'));

        // Opciones cerradas: valores fuera de la lista no pasan.
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), ['d1_autoriza' => 'cualquier cosa', 'e1_criticidad' => 'Urgentísima'] + $this->datosCliente())
            ->assertSessionHasErrors(['d1_autoriza', 'e1_criticidad']);
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), ['e1_criticidad' => 'Alta', 'e1_entornos' => 'P+Q', 'i1_estado' => 'Con otro proveedor'] + $this->datosCliente())
            ->assertSessionHasNoErrors();
        $this->assertSame('Alta', $c->fresh()->dato('e1_criticidad'));
    }

    public function test_los_tribunales_son_cdmx_y_el_cliente_no_los_cambia(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'efectivo', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();
        $this->actingAs($user, 'web')->get(route('client.contracts.show', [$c, 'paso' => 'datos']))->assertDontSee('name="jurisdiccion"', false);
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), ['jurisdiccion' => 'Monterrey'] + $this->datosCliente())->assertSessionHasNoErrors();
        $this->assertSame('Ciudad de México', $c->fresh()->dato('jurisdiccion'));
    }

    public function test_qr_del_contrato_completo_y_expediente(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $c = $this->contratoFirmado($client, $user);

        $url = $c->urlVerificacion();
        $this->get($url)->assertOk()->assertSee('Documento auténtico')->assertSee($c->signed_sha256);
        // Sin el token del QR no muestra nada (no se pueden recorrer folios).
        $this->get(route('verify.contract', ['folio' => $c->folio, 't' => 'otro']))->assertOk()->assertSee('No se puede verificar');

        $p = $c->fresh()->progreso();
        $this->assertSame('ine', $p['siguiente']['clave']);
        $this->assertGreaterThan(50, $p['porcentaje']);
        $this->actingAs($this->staff, 'consultant')->get(route('admin.contracts.show', $c))->assertOk()->assertSee('Recordárselo por correo');
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.remind', $c), ['tipo' => 'ine'])->assertSessionHas('status');
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'solo falta tu INE'));
    }

    public function test_recordatorios_automaticos_respetan_espera_y_maximo(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'pago_clabe' => '012180001234567890', 'pago_banco' => 'BBVA', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();

        $this->artisan('cometax:recordatorios')->assertSuccessful();
        $this->assertSame(0, $c->events()->where('event', 'recordatorio_enviado')->count()); // recién enviado: aún no

        foreach ([4, 8, 12, 16] as $dias) {
            $this->travel($dias === 4 ? 4 : 4)->days();
            $this->artisan('cometax:recordatorios')->assertSuccessful();
        }
        $this->assertSame(3, $c->events()->where('event', 'recordatorio_enviado')->count()); // máximo 3
    }

    public function test_aviso_de_privacidad_publico_y_enlazado(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('Aviso de privacidad')->assertSee('ARCO');
        $this->get(route('account-request.create'))->assertSee(route('privacy'));
    }

    public function test_aprobar_dos_veces_no_da_403(): void
    {
        $lead = Lead::create(['name' => 'Ana', 'email' => 'nueva@acme.mx', 'source' => 'solicitud_cuenta', 'status' => 'nuevo', 'interest' => 'x', 'message' => 'hola hola hola']);
        $this->actingAs($this->staff, 'consultant')->post(route('admin.requests.approve', $lead), ['client_name' => 'Nueva SA'])
            ->assertRedirect()->assertSessionHas('status');
        $clientId = $lead->fresh()->client_id;

        $this->actingAs($this->staff, 'consultant')->post(route('admin.requests.approve', $lead), ['client_name' => 'Nueva SA'])
            ->assertRedirect(route('admin.contracts.create', ['tipo' => 'contrato', 'client' => $clientId]));
        $this->assertSame(1, User::where('email', 'nueva@acme.mx')->count());
    }

    public function test_aceptar_exige_el_intercambio_de_ine_por_correo(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $c = $this->contratoFirmado($client, $user);

        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.accept', $c), ['confirmo' => 1])
            ->assertSessionHasErrors(['ine_recibida', 'ine_enviada']);
        $this->assertSame('firmado', $c->fresh()->status);

        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.accept', $c), ['confirmo' => 1, 'ine_recibida' => 1, 'ine_enviada' => 1])
            ->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('vigente', $c->status);
        $this->assertTrue($c->events()->where('event', 'ine_del_cliente_recibida_por_correo')->exists());
        $this->assertTrue($c->events()->where('event', 'ine_de_prestadores_enviada_por_correo')->exists());
        $archivos = Storage::disk('local')->allFiles('contratos/'.$c->folio);
        $this->assertEmpty(array_filter($archivos, fn ($f) => str_contains($f, 'identificacion')), 'no se guarda ninguna INE');
    }

    public function test_la_clave_de_elector_se_valida(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'pago_clabe' => '012180001234567890', 'pago_banco' => 'BBVA · Joseph', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), ['cli_id_numero' => '12345'] + $this->datosCliente())
            ->assertSessionHasErrors('cli_id_numero');
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), ['cli_id_tipo' => 'pasaporte', 'cli_id_numero' => 'G12345678'] + $this->datosCliente())
            ->assertSessionHasNoErrors();
        $this->assertSame('Pasaporte G12345678', $c->fresh()->dato('cli_id'));
    }

    public function test_el_codigo_equivocado_no_firma_y_queda_en_bitacora(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'jose', 'metodo' => 'efectivo', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $this->datosCliente());
        $this->leerDocumento($user, $c);
        $this->actingAs($user, 'web')->postJson(route('client.contracts.code', $c))->assertOk();

        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), [
            'metodo' => 'trazo', 'firma_png' => $this->firmaPng(), 'identificacion' => [UploadedFile::fake()->image('ine.jpg')],
            'acepto_leer' => 1, 'acepto_firma' => 1, 'codigo' => '000000',
        ])->assertSessionHasErrors('codigo');

        $this->assertSame('enviado', $c->fresh()->status);
        $this->assertTrue(ContractEvent::where('event', 'codigo_incorrecto')->exists());
    }

    public function test_el_equipo_viendo_como_cliente_no_puede_firmar(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'pago_clabe' => '012180001234567890', 'pago_banco' => 'BBVA · Joseph', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();

        $this->actingAs($this->staff, 'consultant')->post(route('admin.clients.impersonate', $client))->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('staff_access_logs', ['client_id' => $client->id, 'consultant_id' => $this->staff->id]);

        $this->get(route('client.contracts.show', $c))->assertOk()->assertSee('solo lo puede hacer el cliente');
        $this->postJson(route('client.contracts.code', $c))->assertForbidden();
        $this->put(route('client.contracts.data', $c), $this->datosCliente())->assertSessionHasErrors('vista');
        $this->assertNull($c->fresh()->dato('cli_rfc'));
    }

    public function test_una_bitacora_editada_en_la_base_se_detecta(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $c = $this->contratoFirmado($client, $user);
        $this->assertTrue(app(Bitacora::class)->verificar($c)['ok']);

        $evento = $c->events()->where('event', 'firmado_por_cliente')->first();
        ContractEvent::whereKey($evento->id)->update(['ip' => '10.0.0.1']);

        $r = app(Bitacora::class)->verificar($c->fresh());
        $this->assertFalse($r['ok']);
        $this->assertSame($evento->id, $r['roto_en']);
    }

    public function test_peticion_de_proyecto_termina_en_ficha_firmada(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->actingAs($user, 'web')->post(route('client.requests.store'), [
            'kind' => 'modulo', 'title' => 'Cotizaciones', 'objective' => 'Que ventas cotice solo.', 'priority' => 'alta',
        ])->assertRedirect(route('client.requests.index'));
        $r = ProjectRequest::firstOrFail();
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'Petición de'));

        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'ficha_proyecto', 'project_request_id' => $r->id, 'enviar' => 1,
            'data' => ['proyecto' => 'Cotizaciones', 'objetivo' => 'Cotizar solo', 'entregables' => '3 pantallas', 'fuera_alcance' => 'App móvil', 'criterios' => 'Genera PDF', 'tamano' => 'chico'],
        ])->assertSessionHasNoErrors();
        $ficha = Contract::where('kind', 'ficha_proyecto')->firstOrFail();
        $this->assertSame('cotizada', $r->fresh()->status);
        $this->assertNotNull($ficha->dato('_firma_box'));

        $this->actingAs($user, 'web')->get(route('client.contracts.show', $ficha))->assertOk()->assertSee('Revisa');
        $this->leerDocumento($user, $ficha);
        $this->actingAs($user, 'web')->postJson(route('client.contracts.code', $ficha))->assertOk();
        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $ficha), [
            'metodo' => 'trazo', 'firma_png' => $this->firmaPng(), 'acepto_leer' => 1, 'acepto_firma' => 1, 'codigo' => $this->codigoEnviado(),
        ])->assertSessionHasNoErrors();
        $this->assertSame('firmado', $ficha->fresh()->status);

        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.accept', $ficha), ['confirmo' => 1]);
        $this->assertSame('aceptada', $r->fresh()->status);
    }

    public function test_firma_subiendo_pdf(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'pago_clabe' => '012180001234567890', 'pago_banco' => 'BBVA · Joseph', 'anexo_f' => 'no'],
        ]);
        $c = Contract::firstOrFail();
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $this->datosCliente());

        $this->actingAs($user, 'web')->get(route('client.contracts.preview', [$c, 'modo' => 'firmar']))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->leerDocumento($user, $c);

        $this->actingAs($user, 'web')->postJson(route('client.contracts.code', $c));
        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), [
            'metodo' => 'pdf', 'pdf_firmado' => UploadedFile::fake()->createWithContent('firmado.pdf', $this->pdfDePrueba(3)),
            'identificacion' => [UploadedFile::fake()->image('ine.jpg')],
            'acepto_leer' => 1, 'acepto_firma' => 1, 'codigo' => $this->codigoEnviado(),
        ])->assertSessionHasNoErrors();

        $c->refresh();
        $this->assertSame('pdf', $c->signature_method);
        $this->assertNotNull($c->uploaded_pdf_sha256);
        $this->assertNotNull($c->signed_path);
    }

    public function test_mensajes_en_los_dos_sentidos(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.messages.store', $client), ['subject' => 'Hola', 'body' => 'Bienvenida'])->assertRedirect();
        Mail::assertSent(CorreoCometax::class, fn ($m) => $m->hasTo('ana@acme.mx') && $m->asunto === 'Hola');

        $this->actingAs($user, 'web')->get(route('client.messages'))->assertOk()->assertSee('Bienvenida');
        $this->assertNotNull(ClientMessage::first()->fresh()->read_at);

        $this->actingAs($user, 'web')->post(route('client.messages.store'), ['body' => 'Gracias'])->assertRedirect();
        $this->assertSame('cliente', ClientMessage::latest('id')->first()->sender);

        $this->actingAs($this->staff, 'consultant')->post(route('admin.messages.broadcast'), ['clients' => ['todos'], 'subject' => 'Aviso', 'body' => 'Mantenimiento'])->assertRedirect();
        $this->assertSame(3, ClientMessage::count());
    }

    public function test_terminos_nuevos_se_publican_y_se_aceptan(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.terms.store'), [
            'version' => '1.1', 'title' => 'Términos', 'summary' => 'Cambia el horario', 'effective_at' => now()->addDays(14)->toDateString(),
            'file' => UploadedFile::fake()->createWithContent('t.pdf', $this->pdfDePrueba(1)),
        ])->assertSessionHasNoErrors();
        $t = TermsVersion::firstOrFail();
        $this->actingAs($this->staff, 'consultant')->post(route('admin.terms.publish', $t), ['avisar' => 1]);
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'v1.1'));

        $this->actingAs($user, 'web')->get(route('client.terms'))->assertOk()->assertSee('Cambia el horario');
        $this->actingAs($user, 'web')->post(route('client.terms.accept', $t), ['acepto' => 1])->assertRedirect(route('client.terms'));
        $this->assertDatabaseHas('terms_acceptances', ['terms_version_id' => $t->id, 'client_id' => $client->id, 'user_id' => $user->id]);
    }

    public function test_pantallas_principales_cargan(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        foreach (['dashboard', 'client.contracts', 'client.requests.index', 'client.requests.create', 'client.messages', 'client.terms', 'client.help'] as $r) {
            $this->actingAs($user, 'web')->get(route($r))->assertOk();
        }
        foreach (['admin.contracts.index', 'admin.contracts.create', 'admin.requests.index', 'admin.project-requests.index', 'admin.messages.index', 'admin.terms.index'] as $r) {
            $this->actingAs($this->staff, 'consultant')->get(route($r))->assertOk();
        }
        $this->get(route('verify.show'))->assertOk();
        $this->get(route('password.client.request'))->assertOk();
    }

    public function test_testigo_opcional_firma_en_el_portal_y_sin_testigo_la_linea_se_cancela(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $this->subirPlantilla(true);
        $this->actingAs($this->staff, 'consultant')->post(route('admin.contracts.store'), [
            'client_id' => $client->id, 'kind' => 'contrato', 'enviar' => 1,
            'data' => ['cobra' => 'joseph', 'metodo' => 'transferencia', 'pago_clabe' => '012180001234567890', 'pago_banco' => 'BBVA · Joseph', 'anexo_f' => 'no'],
        ])->assertSessionHasNoErrors();
        $c = Contract::firstOrFail();
        $this->actingAs($user, 'web')->put(route('client.contracts.data', $c), $this->datosCliente())->assertSessionHasNoErrors();
        $this->leerDocumento($user, $c);
        $this->actingAs($user, 'web')->get(route('client.contracts.show', [$c, 'paso' => 'firmar']))->assertSee('Agregar un testigo')
            ->assertSee('He leído el contrato '.$c->folio.', acepto los Términos y condiciones', false)->assertSee('textualmente');
        Mail::assertSent(CorreoCometax::class, fn ($m) => str_contains($m->asunto, 'listo para firmar') && str_contains(implode("\n", $m->lineas), 'envío mi identificación vigente'));
        $this->actingAs($user, 'web')->postJson(route('client.contracts.code', $c))->assertOk();
        $base = ['metodo' => 'trazo', 'firma_png' => $this->firmaPng(), 'acepto_leer' => 1, 'acepto_firma' => 1, 'codigo' => $this->codigoEnviado(), 'con_testigo' => 1];

        // Con testigo hacen falta su nombre y su firma, y no puede ser quien firma.
        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), $base)->assertSessionHasErrors(['testigo_nombre', 'testigo_png']);
        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), $base + ['testigo_nombre' => $c->fresh()->dato('cli_firmante'), 'testigo_png' => $this->firmaPng()])
            ->assertSessionHasErrors('testigo_nombre');

        $this->actingAs($user, 'web')->post(route('client.contracts.sign', $c), $base + ['testigo_nombre' => 'Laura  Gómez Ruiz', 'testigo_png' => $this->firmaPng()])
            ->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('firmado', $c->status);
        $this->assertSame('Laura Gómez Ruiz', $c->dato('_testigo')['nombre']);
        $this->assertTrue(Storage::disk('local')->exists($c->dato('_testigo')['path']));
        $this->assertStringContainsString('Firma como testigo Laura Gómez Ruiz', $c->dato('_consentimiento'));
        $ev = $c->events()->where('event', 'firmado_por_cliente')->first();
        $this->assertSame('Laura Gómez Ruiz', $ev->details['testigo']);
        $this->assertSame($c->dato('_testigo')['sha256'], $ev->details['testigo_firma_sha256']);
        $this->assertTrue(app(Bitacora::class)->verificar($c)['ok']);
    }

    public function test_sin_testigo_queda_registrado_como_nulo(): void
    {
        [$client, $user] = $this->clienteConAdmin();
        $c = $this->contratoFirmado($client, $user, conMapa: true);
        // Ya firmado, el botón del correo de la INE trae la frase explícita.
        $this->actingAs($user, 'web')->get(route('client.contracts.show', $c))->assertOk()
            ->assertSee(rawurlencode('He leído el contrato '.$c->folio), false)
            ->assertSee('textualmente');

        // Ejemplo en PDF de cómo mandar la INE: lo ve el cliente del contrato, nadie más.
        $res = $this->actingAs($user, 'web')->get(route('client.contracts.ine-example', $c))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $otro = Client::create(['name' => 'Otro', 'slug' => 'otro'])->users()->create(['name' => 'O', 'email' => 'o@o.mx', 'password' => 'x', 'role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($otro, 'web')->get(route('client.contracts.ine-example', $c))->assertForbidden();
        $this->assertNull($c->dato('_testigo'));
        $this->assertNull($c->events()->where('event', 'firmado_por_cliente')->first()->details['testigo']);
    }

    public function test_vigencia_precio_congelado_se_renueva_y_mes_a_mes_sigue_sin_renovar(): void
    {
        $c = new Contract(['data' => ['plan_inicio' => '2027-01-01', 'plan_hasta' => '2027-06-30', 'modalidad' => 'congelado']]);

        Carbon::setTestNow(Carbon::parse('2027-06-20', 'America/Mexico_City'));
        $v = $c->vigencia();
        $this->assertSame(0, $v['renovaciones']);
        $this->assertSame('2027-06-30', $v['hasta']->toDateString());
        $this->assertSame('2027-06-17', $v['aviso_limite']->toDateString());

        // Pasados los 6 meses se renueva solo: periodo 1-jul a 31-dic.
        Carbon::setTestNow(Carbon::parse('2027-08-15', 'America/Mexico_City'));
        $v = $c->vigencia();
        $this->assertSame(1, $v['renovaciones']);
        $this->assertSame('2027-07-01', $v['periodo_inicio']->toDateString());
        $this->assertSame('2027-12-31', $v['hasta']->toDateString());
        $this->assertGreaterThan(0, $v['dias_restantes']);
        $this->assertFalse($v['minimo_cumplido']);

        Carbon::setTestNow(Carbon::parse('2028-02-01', 'America/Mexico_City'));
        $this->assertSame(2, $c->vigencia()['renovaciones']);

        // Mes a mes: mínimo 1-ene a 31-mar; después sigue por meses.
        $m = new Contract(['data' => ['plan_inicio' => '2027-01-01', 'plan_hasta' => '2027-03-31', 'modalidad' => 'mesames']]);
        Carbon::setTestNow(Carbon::parse('2027-05-10', 'America/Mexico_City'));
        $v = $m->vigencia();
        $this->assertTrue($v['minimo_cumplido']);
        $this->assertSame('2027-06-01', $v['proximo_mes']->toDateString());
        $this->assertSame('2027-05-18', $v['aviso_limite']->toDateString());
        $this->assertLessThan(0, $v['dias_restantes']);

        Carbon::setTestNow();
    }

    public function test_la_solicitud_con_plan_prepara_el_contrato_con_ese_plan(): void
    {
        // Desde la landing: ?plan=growth deja el plan marcado.
        $this->get(route('account-request.create', ['plan' => 'growth']))->assertOk()
            ->assertSee('Plan que quieres activar')->assertSee('value="growth" class="accent-violet-500" checked', false);

        $base = ['name' => 'Luis', 'company' => 'Tacos SA', 'email' => 'luis@tacos.mx', 'interest' => 'Plan mensual (Essential, Growth o Enterprise)',
            'message' => 'Queremos el plan para nuestro sistema de pedidos.', 'privacy' => 1];
        $this->post(route('account-request.store'), $base)->assertSessionHasErrors(['plan', 'modalidad']);
        $this->post(route('account-request.store'), $base + ['plan' => 'growth', 'modalidad' => 'mesames'])->assertSessionHasNoErrors();

        $lead = Lead::firstOrFail();
        $this->assertSame('Plan mensual · Growth · Mes a mes (mínimo 3 meses)', $lead->interest);
        $this->assertSame(['plan' => 'growth', 'modalidad' => 'mesames'], $lead->planElegido());

        $this->actingAs($this->staff, 'consultant')->post(route('admin.requests.approve', $lead), ['client_name' => 'Tacos SA'])->assertRedirect();
        $clientId = User::where('email', 'luis@tacos.mx')->value('client_id');
        $this->actingAs($this->staff, 'consultant')->get(route('admin.contracts.create', ['tipo' => 'contrato', 'client' => $clientId]))
            ->assertOk()->assertSee('pidió el plan')
            ->assertSee('<option value="growth" selected', false)
            ->assertSee('<option value="mesames" selected', false);
    }
}
