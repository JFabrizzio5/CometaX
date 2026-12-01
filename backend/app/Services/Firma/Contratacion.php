<?php

namespace App\Services\Firma;

use App\Models\Client;
use App\Models\Consultant;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\TermsVersion;
use App\Models\User;
use App\Services\Correos;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * El flujo de un documento firmable, de punta a punta. Los controladores solo
 * validan entrada y llaman aquí; cada paso deja su renglón en la bitácora.
 */
class Contratacion
{
    /** Campos que llena el cliente en el contrato (el resto los pone CometaX). */
    public const CAMPOS_CLIENTE = [
        'cli_tipo', 'cli_nombre', 'cli_rfc', 'cli_domicilio', 'cli_firmante', 'cli_cargo', 'cli_id', 'cli_id_tipo', 'cli_id_numero',
        'cli_escritura', 'cli_escritura_fecha', 'cli_notario', 'cli_poder', 'cli_correo', 'cli_emergencia',
        'contrata', 'plan', 'modalidad', 'pago', 'plan_inicio', 'plan_dia_pago', 'plan_adelantadas', 'extra_servicio',
        'factura', 'fac_regimen', 'fac_cp', 'fac_uso', 'fac_correo', 'portafolio',
        'priv_nombre', 'priv_correo', 'priv_whatsapp', 'sensibles',
    ];

    public function __construct(
        private Bitacora $bitacora,
        private GeneradorPdf $pdf,
        private Correos $correos,
    ) {}

    // ------------------------------------------------------------------ CometaX

    public function crear(Client $client, string $kind, array $data, Consultant $por, array $extra = []): Contract
    {
        return DB::transaction(function () use ($client, $kind, $data, $por, $extra) {
            $template = $kind === 'contrato' ? ContractTemplate::current() : null;
            if ($kind === 'contrato' && ! $template) {
                throw ValidationException::withMessages(['template' => 'Primero sube la plantilla del contrato firmada por los prestadores.']);
            }

            if ($kind === 'contrato') {
                $data = array_merge(array_filter(config('cometax.contrato_defaults')), array_filter($data, fn ($v) => $v !== null && $v !== ''));

                // Transferencia sin CLABE capturada: la cuenta configurada de quien cobra.
                $cuenta = config('cometax.cuentas.'.($data['cobra'] ?? ''));
                if (($data['metodo'] ?? '') === 'transferencia' && empty($data['pago_clabe']) && ! empty($cuenta['clabe'])) {
                    $data['pago_clabe'] = $cuenta['clabe'];
                    $data['pago_banco'] = $data['pago_banco'] ?? $cuenta['banco'].' · '.config('cometax.prestadores.'.$data['cobra']);
                }
                // Dólares: la cláusula Sexta dice «moneda nacional», así que se pacta como condición
                // particular (Anexo F, que prevalece) con la regla de la Ley Monetaria.
                if (($data['moneda'] ?? 'MXN') === 'USD') {
                    $usd = 'Moneda: las partes acuerdan que la contraprestación de este contrato se expresa en dólares de los Estados Unidos de América (USD), con el IVA en la misma moneda. '
                        .'Conforme al artículo 8 de la Ley Monetaria, EL CLIENTE puede pagar el equivalente en moneda nacional al tipo de cambio FIX publicado por el Banco de México en el Diario Oficial de la Federación el día hábil anterior al pago. '
                        .'Los comprobantes fiscales se emiten en USD con ese tipo de cambio.';
                    $data['anexo_f'] = 'si';
                    $data['condiciones_particulares'] = trim(($data['condiciones_particulares'] ?? '')."\n".$usd);
                }

                // Ambos: cada pago se divide; las dos cuentas configuradas, cada quien factura su parte.
                if (($data['cobra'] ?? '') === 'ambos') {
                    $data['reparto'] = $data['reparto'] ?? '50 % a cada uno';
                    unset($data['pago_clabe'], $data['pago_banco']);
                    $todas = collect(config('cometax.cuentas'))->filter(fn ($c) => $c['clabe']);
                    if (($data['metodo'] ?? '') === 'transferencia' && $todas->count() === 2) {
                        $data['_cuentas'] = $todas->map(fn ($c, $k) => ['titular' => config('cometax.prestadores.'.$k), 'clabe' => $c['clabe'], 'banco' => $c['banco']])->values()->all();
                        $data['pago_clabe'] = $todas->pluck('clabe')->implode(' / ');
                        $data['pago_banco'] = $todas->map(fn ($c, $k) => $c['banco'].' · '.Str::of(config('cometax.prestadores.'.$k))->before(' '))->implode(' / ');
                    }
                }
            }

            $c = Contract::create([
                'client_id' => $client->id,
                'kind' => $kind,
                'folio' => $this->siguienteFolio($kind),
                'title' => $extra['title'] ?? (Contract::KINDS[$kind].' · '.$client->name),
                'status' => 'borrador',
                'data' => $data,
                'contract_template_id' => $template?->id,
                'terms_version_id' => TermsVersion::current()?->id,
                'project_id' => $extra['project_id'] ?? null,
                'project_request_id' => $extra['project_request_id'] ?? null,
                'created_by' => $por->id,
            ]);

            $this->bitacora->registrar($c, 'creado', $por, ['tipo' => $kind]);

            return $c;
        });
    }

    /** Congela el documento que verá el cliente (y su huella) y le avisa por correo. */
    public function enviar(Contract $c, Consultant $por): void
    {
        if (! in_array($c->status, ['borrador', 'enviado'], true)) {
            throw ValidationException::withMessages(['status' => 'Este documento ya no se puede reenviar.']);
        }

        if ($c->kind === 'contrato') {
            $bin = Storage::disk('local')->get($c->template->file_path);
            $paginas = $c->template->pages;
        } else {
            $f = $this->pdf->fichaFuente($c);
            $bin = $f['pdf'];
            $paginas = $f['paginas'];
            $c->data = array_merge($c->data ?? [], ['_firma_box' => $f['firma_box']]);
        }

        $path = "contratos/{$c->folio}/enviado.pdf";
        Storage::disk('local')->put($path, $bin);

        // Anexo A: copia congelada de los catálogos vigentes para este documento.
        $anexos = [];
        foreach (config('cometax.anexos_catalogo') as $clave => $a) {
            if (! in_array($c->kind, $a['para'], true) || ! Storage::disk('local')->exists($a['ruta'])) {
                continue;
            }
            $copia = "contratos/{$c->folio}/anexo-{$a['letra']}-{$clave}.pdf";
            $contenido = Storage::disk('local')->get($a['ruta']);
            Storage::disk('local')->put($copia, $contenido);
            $anexos[] = ['clave' => $clave, 'letra' => $a['letra'], 'nombre' => $a['nombre'], 'path' => $copia, 'sha256' => hash('sha256', $contenido)];
        }
        $c->data = array_merge($c->data ?? [], ['_anexos' => $anexos]);

        $c->fill([
            'source_path' => $path,
            'source_sha256' => hash('sha256', $bin),
            'source_pages' => $paginas,
            'status' => 'enviado',
            'sent_at' => now(),
        ])->save();

        $this->bitacora->registrar($c, 'enviado', $por, [
            'sha256_enviado' => $c->source_sha256,
            'hojas' => $paginas,
            'terminos' => $c->termsVersion?->version,
            'anexos' => array_map(fn ($a) => $a['nombre'].' · '.$a['sha256'], $anexos),
            'correo' => $this->correos->documentoEnviado($c),
        ]);
    }

    /**
     * @param  array{ine_recibida?: bool, ine_enviada?: bool}  $ine  confirmaciones del intercambio de INE por correo
     */
    public function aceptar(Contract $c, Consultant $por, Request $request, array $ine = []): void
    {
        if ($c->status !== 'firmado') {
            throw ValidationException::withMessages(['status' => 'Solo se acepta un documento firmado por el cliente.']);
        }

        // Todo o nada: si el PDF final no se puede generar, no queda una aceptación a medias.
        [$final, $ultimo, $idsPrestadores] = DB::transaction(function () use ($c, $por, $request, $ine) {
            // Las INE no se guardan en el servidor: queda registrado que se intercambiaron por correo.
            if (! empty($ine['ine_recibida']) && ! $c->events()->where('event', 'ine_del_cliente_recibida_por_correo')->exists()) {
                $this->bitacora->registrar($c, 'ine_del_cliente_recibida_por_correo', $por, ['buzon' => config('cometax.buzon'), 'identificacion' => $c->dato('cli_id')]);
            }
            // Frente de las INE de los prestadores: si están cargadas se adjuntan solas al correo
            // de aceptación con la leyenda del folio; si no, vale la confirmación manual.
            $idsPrestadores = $c->kind === 'contrato' ? $this->pdf->identificacionesPrestadores($c->loadMissing('client')) : null;
            if ($idsPrestadores) {
                $this->bitacora->registrar($c, 'ine_de_prestadores_enviada_por_correo', $por, [
                    'a' => $c->signer_email, 'adjunto' => "{$c->folio}-anexo-H-prestadores.pdf", 'sha256' => hash('sha256', $idsPrestadores),
                ]);
            } elseif (! empty($ine['ine_enviada'])) {
                $this->bitacora->registrar($c, 'ine_de_prestadores_enviada_por_correo', $por, ['a' => $c->signer_email]);
            }

            $c->fill(['accepted_at' => now(), 'accepted_by' => $por->id, 'accepted_ip' => $request->ip()])->save();
            $this->bitacora->registrar($c, 'aceptado_por_cometax', $por);

            $c->refresh()->load('events', 'client', 'template', 'termsVersion', 'signer', 'acceptedBy');
            $final = $this->pdf->ejemplar($c, 'final', $c->events->all());
            $path = "contratos/{$c->folio}/final.pdf";
            Storage::disk('local')->put($path, $final['pdf']);

            $c->fill([
                'status' => 'vigente',
                'final_path' => $path,
                'final_sha256' => hash('sha256', $final['pdf']),
                'data' => array_merge($c->data ?? [], ['_codigos_final' => $final['codigos']]),
            ])->save();

            $ev = $this->bitacora->registrar($c, 'ejemplar_final_generado', null, [
                'sha256' => $c->final_sha256, 'hojas' => $final['paginas'],
            ], $request, 'sistema');

            $c->projectRequest?->update(['status' => 'aceptada']);

            return [$final, $ev->hash, $idsPrestadores];
        });

        if (! $this->correos->documentoAceptado($c, $final['pdf'], $ultimo, $idsPrestadores)) {
            $this->bitacora->registrar($c, 'correo_de_aceptacion_fallido', $por, ['a' => $c->signer_email]);
        }
    }

    public function rechazar(Contract $c, Consultant $por, string $motivo): void
    {
        if (! in_array($c->status, ['firmado'], true)) {
            throw ValidationException::withMessages(['status' => 'Solo se pide corrección de un documento firmado.']);
        }

        $c->fill(['status' => 'rechazado', 'rejected_reason' => $motivo, 'otp_verified_at' => null])->save();
        $this->bitacora->registrar($c, 'correccion_solicitada', $por, ['motivo' => $motivo, 'firma_anterior_sha256' => $c->signed_sha256]);
        $this->correos->documentoRechazado($c);
    }

    public function cancelar(Contract $c, Consultant $por, ?string $motivo): void
    {
        $c->update(['status' => 'cancelado']);
        $this->bitacora->registrar($c, 'cancelado', $por, ['motivo' => $motivo]);
    }

    // ------------------------------------------------------------------ cliente

    public function registrarVista(Contract $c, User $user): void
    {
        // El equipo viendo «como cliente» no cuenta como que el cliente lo abrió.
        if (session()->has('impersonator_consultant_id')) {
            return;
        }
        if (! $c->viewed_at) {
            $c->update(['viewed_at' => now()]);
            $this->bitacora->registrar($c, 'abierto_por_cliente', $user);
        }
    }

    public function guardarDatos(Contract $c, User $user, array $datos): void
    {
        $c->data = array_merge($c->data ?? [], $datos);
        $c->save();
        $this->bitacora->registrar($c, 'datos_capturados', $user, ['campos' => array_keys(array_filter($datos, 'filled'))]);
    }

    public function registrarLecturaDocumento(Contract $c, User $user, int $segundos, int $paginas): void
    {
        $this->bitacora->registrar($c, 'documento_leido', $user, [
            'segundos_leyendo' => $segundos, 'paginas' => $paginas, 'hasta_el_final' => true,
        ]);
    }

    public function registrarLecturaTerminos(Contract $c, User $user, TermsVersion $t, int $segundos, int $paginas): void
    {
        $this->bitacora->registrar($c, 'terminos_leidos', $user, [
            'version' => $t->version,
            'sha256' => $t->sha256,
            'segundos_leyendo' => $segundos,
            'paginas' => $paginas,
            'hasta_el_final' => true,
            'acepta' => true,
            'ligado_a' => $c->folio,
        ]);
    }

    /** Vista previa con marca de agua, o copia limpia para imprimir y firmar a mano. */
    public function vistaPrevia(Contract $c, User $user, bool $paraFirmar = false): string
    {
        if (! session()->has('impersonator_consultant_id')) {
            $this->bitacora->registrar($c, $paraFirmar ? 'copia_para_firmar_descargada' : 'vista_previa_abierta', $user);
        }

        return $this->pdf->ejemplar($c->load('client', 'template'), $paraFirmar ? 'para_firmar' : 'vista_previa')['pdf'];
    }

    /** Manda un código de 6 dígitos al correo del firmante. */
    public function enviarCodigo(Contract $c, User $user): void
    {
        if ($c->otp_sent_at && $c->otp_sent_at->gt(now()->subSeconds(45))) {
            throw ValidationException::withMessages(['codigo' => 'Espera unos segundos antes de pedir otro código.']);
        }

        $codigo = (string) random_int(100000, 999999);
        $c->fill([
            'otp_hash' => Hash::make($codigo),
            'otp_sent_at' => now(),
            'otp_expires_at' => now()->addMinutes(config('cometax.firma.otp_minutos')),
            'otp_attempts' => 0,
            'otp_verified_at' => null,
        ])->save();

        $enviado = $this->correos->codigoFirma($c, $user, $codigo);
        $this->bitacora->registrar($c, 'codigo_enviado', $user, ['a' => $user->email, 'correo' => $enviado]);
    }

    /**
     * Firma. $firma = ['metodo' => 'trazo', 'png' => binario] o ['metodo' => 'pdf', 'archivo' => UploadedFile].
     *
     * @param  array<int, UploadedFile>  $identificaciones
     */
    public function firmar(Contract $c, User $user, string $codigo, array $firma, array $identificaciones, string $consentimiento, Request $request): void
    {
        $this->verificarCodigo($c, $user, $codigo);

        // Guardar la firma, la bitácora y el PDF firmado es todo o nada.
        [$firmado, $ultimo] = DB::transaction(function () use ($c, $user, $firma, $identificaciones, $consentimiento, $request) {
            $dir = "contratos/{$c->folio}/firma-".now()->format('YmdHis');
            $ids = [];
            foreach ($identificaciones as $i => $file) {
                $bin = $file->get();
                $p = "{$dir}/identificacion-".($i + 1).'.'.$file->extension();
                Storage::disk('local')->put($p, $bin);
                $ids[] = ['path' => $p, 'nombre' => $file->getClientOriginalName(), 'sha256' => hash('sha256', $bin)];
            }

            $campos = [
                'signature_method' => $firma['metodo'],
                'signature_path' => null, 'signature_sha256' => null,
                'uploaded_pdf_path' => null, 'uploaded_pdf_sha256' => null,
                'identity_files' => $ids ?: $c->identity_files,
                'signer_user_id' => $user->id,
                'signer_name' => $c->dato('cli_firmante') ?: $user->name,
                'signer_email' => $user->email,
                'signer_ip' => $request->ip(),
                'signer_user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'signed_at' => now(),
                'otp_verified_at' => now(),
                'otp_hash' => null,
                'rejected_reason' => null,
                'data' => array_merge($c->data ?? [], ['_consentimiento' => $consentimiento]),
            ];

            // Testigo opcional: firma en el mismo acto, en el mismo portal. Sin testigo, la línea se cancela.
            $testigo = null;
            if ($firma['metodo'] === 'trazo' && ! empty($firma['testigo']['png'])) {
                Storage::disk('local')->put("{$dir}/testigo.png", $firma['testigo']['png']);
                $testigo = [
                    'nombre' => $firma['testigo']['nombre'],
                    'path' => "{$dir}/testigo.png",
                    'sha256' => hash('sha256', $firma['testigo']['png']),
                ];
            }
            $campos['data']['_testigo'] = $testigo;

            if ($firma['metodo'] === 'trazo') {
                Storage::disk('local')->put("{$dir}/firma.png", $firma['png']);
                $campos['signature_path'] = "{$dir}/firma.png";
                $campos['signature_sha256'] = hash('sha256', $firma['png']);
            } else {
                $bin = $firma['archivo']->get();
                Storage::disk('local')->put("{$dir}/pdf-del-cliente.pdf", $bin);
                $campos['uploaded_pdf_path'] = "{$dir}/pdf-del-cliente.pdf";
                $campos['uploaded_pdf_sha256'] = hash('sha256', $bin);
            }

            $c->fill($campos)->save();

            $this->bitacora->registrar($c, 'codigo_confirmado', $user, [], $request);
            $this->bitacora->registrar($c, 'firmado_por_cliente', $user, [
                'metodo' => $firma['metodo'],
                'firma_sha256' => $c->signature_sha256,
                'pdf_subido_sha256' => $c->uploaded_pdf_sha256,
                'identificaciones' => array_column($ids, 'sha256'),
                'consentimiento_sha256' => hash('sha256', $consentimiento),
                'testigo' => $testigo['nombre'] ?? null,
                'testigo_firma_sha256' => $testigo['sha256'] ?? null,
            ], $request);

            $c->refresh()->load('events', 'client', 'template', 'termsVersion', 'signer');
            $firmado = $this->pdf->ejemplar($c, 'firmado', $c->events->all());
            $path = "{$dir}/firmado.pdf";
            Storage::disk('local')->put($path, $firmado['pdf']);

            $c->fill([
                'status' => 'firmado',
                'signed_path' => $path,
                'signed_sha256' => hash('sha256', $firmado['pdf']),
                'data' => array_merge($c->data ?? [], ['_codigos_firmado' => $firmado['codigos']]),
            ])->save();

            $ev = $this->bitacora->registrar($c, 'ejemplar_firmado_generado', null, [
                'sha256' => $c->signed_sha256, 'hojas' => $firmado['paginas'],
            ], $request, 'sistema');

            return [$firmado, $ev->hash];
        });

        $this->correos->documentoFirmado($c, $firmado['pdf'], $ultimo);
    }

    private function verificarCodigo(Contract $c, User $user, string $codigo): void
    {
        $falla = fn (string $m) => throw ValidationException::withMessages(['codigo' => $m]);

        if (! $c->otp_hash || ! $c->otp_expires_at) {
            $falla('Primero pide el código a tu correo.');
        }
        if ($c->otp_expires_at->isPast()) {
            $falla('El código venció. Pide uno nuevo.');
        }
        // Tope acumulado: pedir códigos nuevos no reinicia la cuenta de fallos del día.
        $fallosDia = $c->events()->where('event', 'codigo_incorrecto')->where('created_at', '>=', now()->subDay())->count();
        if ($fallosDia >= config('cometax.firma.otp_fallos_dia', 10)) {
            $falla('Demasiados códigos equivocados hoy. Por seguridad, escríbenos a '.config('cometax.buzon').' para continuar.');
        }
        // Consumir el intento de forma atómica (dos peticiones a la vez no se saltan el límite).
        $consumido = Contract::whereKey($c->id)->where('otp_attempts', '<', config('cometax.firma.otp_intentos'))->increment('otp_attempts');
        if (! $consumido) {
            $falla('Demasiados intentos. Pide un código nuevo.');
        }
        if (! Hash::check(trim($codigo), $c->otp_hash)) {
            $this->bitacora->registrar($c, 'codigo_incorrecto', $user);
            $falla('El código no coincide.');
        }
    }

    private function siguienteFolio(string $kind): string
    {
        $pref = ['contrato' => 'CTX', 'ficha_proyecto' => 'FP', 'orden_servicio' => 'OS'][$kind] ?? 'DOC';
        $anio = Carbon::now()->year;
        $n = Contract::where('folio', 'like', "{$pref}-{$anio}-%")->count() + 1;

        do {
            $folio = sprintf('%s-%d-%04d', $pref, $anio, $n++);
        } while (Contract::where('folio', $folio)->exists());

        return $folio;
    }
}
