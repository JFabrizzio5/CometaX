<?php

namespace App\Services;

use App\Mail\CorreoCometax;
use App\Models\Client;
use App\Models\ClientMessage;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\ProjectRequest;
use App\Models\SolutionReport;
use App\Models\TermsVersion;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Todos los correos del proceso: a quién van, qué dicen y qué adjuntan.
 * Cada uno lleva copia oculta al buzón de CometaX (y a COMETAX_COPIAS), para
 * que el expediente de correo quede completo aunque falle el sistema.
 */
class Correos
{
    // ------------------------------------------------------------- solicitudes

    public function solicitudRecibida(Lead $lead): bool
    {
        $ok = $this->enviar([$lead->email], new CorreoCometax(
            'Recibimos tu solicitud de cuenta · CometaX',
            'Recibimos tu solicitud',
            [
                'Hola, gracias por escribirnos. Revisamos cada solicitud a mano y te contestamos a este correo en un máximo de **2 días hábiles**.',
                'Si la aprobamos, te llega un enlace para crear tu contraseña. Desde el portal llenas tus datos y firmas tu contrato en línea, sin imprimir nada.',
                'Si necesitas agregar algo, responde a este correo.',
            ],
        ), copias: false);

        $this->enviar([config('cometax.buzon')], new CorreoCometax(
            'Nueva solicitud de cuenta · '.($lead->company ?: $lead->name),
            'Nueva solicitud de cuenta',
            [
                '**'.$this->md($lead->name).'**'.($lead->company ? ' · '.$this->md($lead->company) : '').' · '.$this->md($lead->email).($lead->phone ? ' · '.$this->md($lead->phone) : ''),
                'Le interesa: **'.$this->md($lead->interest ?: 'no lo dijo').'**',
                $this->texto($lead->message),
            ],
            ['Revisar solicitud', route('admin.requests.index')],
            responderA: $lead->email,
        ), copias: true);

        return $ok;
    }

    public function cuentaAprobada(User $user): bool
    {
        return $this->enviar([$user->email], new CorreoCometax(
            'Tu cuenta en CometaX está lista',
            'Tu cuenta está lista',
            [
                'Hola '.$this->md($user->name).', aprobamos tu solicitud. Crea tu contraseña con el botón (el enlace vence en 7 días).',
                '**Lo que sigue:** cuando te enviemos tu contrato, entra al portal, llena tus datos y fírmalo con el mouse o el trackpad (o sube el PDF firmado). Te confirmamos todo por correo.',
            ],
            ['Crear mi contraseña', $this->enlaceContrasena($user, 7 * 24 * 60)],
        ));
    }

    public function restablecerContrasena(User $user): bool
    {
        return $this->enviar([$user->email], new CorreoCometax(
            'Restablece tu contraseña · CometaX',
            'Restablece tu contraseña',
            ['Pediste cambiar tu contraseña del portal. El enlace vence en 60 minutos. Si no fuiste tú, ignora este correo.'],
            ['Cambiar contraseña', $this->enlaceContrasena($user, 60)],
        ), copias: false);
    }

    public function solicitudRechazada(Lead $lead, ?string $motivo): bool
    {
        return $this->enviar([$lead->email], new CorreoCometax(
            'Sobre tu solicitud en CometaX',
            'Sobre tu solicitud',
            array_filter([
                'Hola '.$this->md($lead->name).', gracias por tu interés. Por ahora no podemos abrir una cuenta para esta solicitud.',
                $motivo ? $this->texto($motivo) : null,
                'Si quieres platicarlo, responde a este correo.',
            ]),
        ));
    }

    // -------------------------------------------------------------- documentos

    public function documentoEnviado(Contract $c): bool
    {
        $esContrato = $c->kind === 'contrato';

        return $this->enviar($this->correosCliente($c->client), new CorreoCometax(
            "{$c->kindLabel()} {$c->folio} listo para firmar",
            "Tu {$c->kindLabel()} está listo para firmar",
            array_filter([
                'Te enviamos **'.$this->md($c->title)."** (folio **{$c->folio}**). Te adjuntamos el documento y los **Términos y condiciones vigentes** para que los tengas a la mano. Se firma en el portal:",
                $esContrato
                    ? "1. **Lees y aceptas los Términos y condiciones** vigentes, hasta el final.\n2. **Tus datos:** llenas solo lo que te toca (razón social, RFC, domicilio, quién firma, facturación).\n3. **Revisas** el contrato ya con tus datos hasta la última hoja.\n4. **Firmas** con el mouse, el trackpad o el dedo (o subes el PDF firmado), confirmando con un código que te llega a este correo.\n5. **Nos mandas copia de tu INE** por correo a ".config('cometax.buzon')." con el asunto «INE · {$c->folio}» y este texto: «".$this->md($c->fraseIne()).'». No se sube al portal; solo la pedimos para dar acceso a tus datos únicamente a quien corresponde y dejar en regla la propiedad e integridad del código. Mira el ejemplo en PDF: '.route('client.contracts.ine-example', $c)
                    : "1. **Revisas** la ficha: objetivo, entregables, lo que queda fuera, fechas y precio.\n2. **Firmas** con el mouse, el trackpad o el dedo (o subes el PDF firmado).\n3. **Confirmas** con un código que te llega a este correo.",
                'Al terminar te llega el PDF firmado. CometaX lo revisa y te envía el ejemplar final aceptado.',
                $c->dato('_mensaje') ? '> '.$this->md($c->dato('_mensaje')) : null,
            ]),
            ['Revisar y firmar', route('client.contracts.show', $c)],
            $this->adjuntosParaFirmar($c),
        ));
    }

    /** Términos vigentes del documento como archivo aparte (antes de aceptar siempre van). */
    private function adjuntoTerminos(Contract $c): array
    {
        $t = $c->termsVersion;

        return $t && Storage::disk('local')->exists($t->file_path)
            ? [[Storage::disk('local')->get($t->file_path), "CometaX-Terminos-y-condiciones-v{$t->version}.pdf"]]
            : [];
    }

    /** Lo que se envía para revisar: el documento tal como se mandó y los términos vigentes. */
    private function adjuntosParaFirmar(Contract $c): array
    {
        $a = [];
        if ($c->source_path && Storage::disk('local')->exists($c->source_path)) {
            $a[] = [Storage::disk('local')->get($c->source_path), "{$c->folio}-para-revisar.pdf"];
        }
        foreach ((array) $c->dato('_anexos', []) as $an) {
            if (Storage::disk('local')->exists($an['path'])) {
                $a[] = [Storage::disk('local')->get($an['path']), 'CometaX-Anexo-'.$an['letra'].'-'.str($an['nombre'])->slug().'.pdf'];
            }
        }
        $t = $c->termsVersion;
        if ($t && Storage::disk('local')->exists($t->file_path)) {
            $a[] = [Storage::disk('local')->get($t->file_path), "CometaX-Terminos-y-condiciones-v{$t->version}.pdf"];
        }

        return $a;
    }

    public function codigoFirma(Contract $c, User $user, string $codigo): bool
    {
        return $this->enviar([$user->email], new CorreoCometax(
            "Tu código para firmar {$c->folio}: {$codigo}",
            'Código para confirmar tu firma',
            [
                'Escribe este código en el portal para firmar **'.$this->md($c->title)."** ({$c->folio}):",
                "# {$codigo}",
                'Vence en '.config('cometax.firma.otp_minutos').' minutos. Si no estás firmando nada, no compartas el código y avísanos respondiendo a este correo.',
            ],
        ), copias: false);
    }

    public function documentoFirmado(Contract $c, string $pdf, string $ultimoHash): bool
    {
        return $this->enviar($this->correosCliente($c->client, $c->signer_email), new CorreoCometax(
            "Firmaste {$c->folio} · {$c->title}",
            'Recibimos tu firma',
            [
                $this->md($c->signer_name).', firmaste **'.$this->md($c->title).'** el '.$c->signed_at->timezone('America/Mexico_City')->format('d/m/Y \a \l\a\s H:i').' (hora de la Ciudad de México). Te adjuntamos el ejemplar firmado.',
                $c->kind === 'contrato'
                    ? 'Solo falta que nos mandes **copia de tu INE** a '.config('cometax.buzon')." con el asunto «INE · {$c->folio}», la leyenda «Copia exclusiva para el contrato CometaX núm. {$c->folio}» y, en el cuerpo del correo, este texto: «".$this->md($c->fraseIne()).'», si aún no lo haces. Al recibirla lo aceptamos, te mandamos las INE de los prestadores y te llega el **ejemplar final**.'.' Mira cómo enviarla en este ejemplo en PDF: '.route('client.contracts.ine-example', $c)
                    : 'CometaX lo revisa y, al aceptarlo, te llega el **ejemplar final**. Mientras tanto no hace falta que hagas nada más.',
                "**Huellas para verificar** (guárdalas: con ellas se comprueba que el documento no cambió):\n\n- Documento firmado: `{$c->signed_sha256}`\n- Último registro de la bitácora: `{$ultimoHash}`",
                'Verifica el contrato completo en cualquier momento: '.$c->urlVerificacion(),
            ],
            ['Ver en el portal', route('client.contracts.show', $c)],
            array_merge([[$pdf, "{$c->folio}-firmado.pdf"]], $this->adjuntoTerminos($c)),
        ));
    }

    public function documentoAceptado(Contract $c, string $pdf, string $ultimoHash, ?string $idsPrestadores = null): bool
    {
        return $this->enviar($this->correosCliente($c->client, $c->signer_email), new CorreoCometax(
            "{$c->kindLabel()} {$c->folio} aceptado · ejemplar final",
            '¡Listo! Tu documento quedó vigente',
            [
                'CometaX aceptó **'.$this->md($c->title)."** (folio **{$c->folio}**). Te adjuntamos el **ejemplar final**, firmado por las dos partes, sellado digitalmente y con los Términos y condiciones como Anexo G."
                    .($idsPrestadores ? ' También va el **Anexo H**: el frente de la INE de los dos prestadores con la leyenda de este contrato.' : ''),
                "**Huellas del ejemplar final:**\n\n- Documento: `{$c->final_sha256}`\n- Último registro de la bitácora: `{$ultimoHash}`",
                'Verifica el contrato completo (estado, anexos y huellas) en '.$c->urlVerificacion().' o con el QR de la constancia. También se puede subir el PDF o escribir el código de cualquier hoja en '.route('verify.show').'.',
            ],
            ['Ver en el portal', route('client.contracts.show', $c)],
            array_values(array_filter([[$pdf, "{$c->folio}-final.pdf"], $idsPrestadores ? [$idsPrestadores, "{$c->folio}-anexo-H-prestadores.pdf"] : null])),
        ));
    }

    public function documentoRechazado(Contract $c): bool
    {
        return $this->enviar($this->correosCliente($c->client, $c->signer_email), new CorreoCometax(
            "{$c->folio}: necesitamos una corrección",
            'Necesitamos una corrección antes de aceptar',
            [
                'Revisamos **'.$this->md($c->title).'** y antes de aceptarlo hace falta corregir algo:',
                '> '.$this->md($c->rejected_reason),
                'Entra al portal, corrige y vuelve a firmar. La firma anterior queda registrada en la bitácora pero sin efecto.',
            ],
            ['Corregir y firmar', route('client.contracts.show', $c)],
        ));
    }

    /**
     * Recordatorio al cliente de lo que le falta. $tipo: firma (lo que siga para firmar),
     * ine (mandar su INE) o vencimiento (fin del plazo forzoso).
     */
    public function recordatorio(Contract $c, string $tipo): bool
    {
        $p = $c->progreso();
        [$asunto, $titulo, $lineas, $boton] = match ($tipo) {
            'ine' => [
                "{$c->folio}: solo falta tu INE",
                'Solo falta tu INE',
                ['Ya firmaste **'.$this->md($c->title).'**. Para aceptarlo y enviarte el ejemplar final solo falta que nos mandes copia de tu INE a '.config('cometax.buzon')." con el asunto «INE · {$c->folio}», la leyenda «Copia exclusiva para el contrato CometaX núm. {$c->folio}» y, en el cuerpo del correo, este texto: «".$this->md($c->fraseIne()).'». Ejemplo en PDF: '.route('client.contracts.ine-example', $c)],
                ['Ver mi contrato', route('client.contracts.show', $c)],
            ],
            'vencimiento' => (function () use ($c) {
                $v = $c->vigencia();
                if ($v['minimo_cumplido']) {
                    return [
                        "{$c->folio}: tu siguiente mes empieza el ".$v['proximo_mes']->format('d/m/Y'),
                        'Tu plan sigue mes a mes',
                        [
                            'Ya cumpliste el mínimo de 3 meses de **'.$this->md($c->title).'**: el plan sigue mes a mes sin que tengas que renovar nada.',
                            'El siguiente mes empieza el **'.$v['proximo_mes']->format('d/m/Y').'**. Si quieres cancelar o cambiar de plan para ese mes, avísanos por correo y WhatsApp a más tardar el '.$v['aviso_limite']->format('d/m/Y').'.',
                        ],
                        ['Ver mi contrato', route('client.contracts.show', $c)],
                    ];
                }

                return [
                    "{$c->folio}: tu plazo ".($v['modalidad'] === 'congelado' ? 'se renueva' : 'mínimo termina').' el '.$v['hasta']->copy()->addDays($v['modalidad'] === 'congelado' ? 1 : 0)->format('d/m/Y'),
                    'Tu plazo está por terminar',
                    [
                        'El plazo de **'.$this->md($c->title).'** termina el **'.$v['hasta']->format('d/m/Y').'** (faltan '.max(0, $v['dias_restantes']).' días).',
                        $v['modalidad'] === 'congelado'
                            ? 'Si nadie avisa lo contrario con 2 semanas de anticipación, se renueva por otros 6 meses al mismo precio. Si quieres pasar a mes a mes o no renovar, avísanos por correo y WhatsApp antes del '.$v['aviso_limite']->format('d/m/Y').'.'
                            : 'Cumplido el mínimo, el plan sigue mes a mes. Si quieres cancelar, avísanos por correo y WhatsApp con 2 semanas de anticipación al siguiente mes.',
                    ],
                    ['Ver mi contrato', route('client.contracts.show', $c)],
                ];
            })(),
            default => [
                "{$c->folio}: te falta un paso para firmar",
                'Tu documento sigue pendiente',
                [
                    '**'.$this->md($c->title)."** está esperando tu firma. Llevas **{$p['hechos']} de {$p['total']}** pasos.",
                    $p['siguiente'] ? 'Lo siguiente: **'.mb_strtolower($p['siguiente']['etiqueta']).'**.' : '',
                    'Te toma unos minutos y se hace en el portal; te llega todo por correo.',
                ],
                ['Continuar', route('client.contracts.show', $c)],
            ],
        };

        return $this->enviar($this->correosCliente($c->client, $c->signer_email), new CorreoCometax($asunto, $titulo, array_filter($lineas), $boton));
    }

    /** Datos para pagar por transferencia: siempre desde el buzón oficial y con copia a los dos. */
    public function datosDePago(Contract $c, string $clabe, string $banco): bool
    {
        $cobra = $c->dato('cobra') === 'ambos'
            ? implode(' y ', config('cometax.prestadores')).' ('.$c->dato('reparto', '50 % a cada uno').'; factura quien recibe cada pago)'
            : (config('cometax.prestadores')[$c->dato('cobra')] ?? null);

        return $this->enviar($this->correosCliente($c->client, $c->signer_email), new CorreoCometax(
            "{$c->folio}: datos para tus pagos por transferencia",
            'Datos para tus pagos',
            array_filter([
                'Estos son los datos para pagar por transferencia (SPEI) lo pactado en **'.$this->md($c->title).'** (folio '.$c->folio.'):',
                "- **CLABE:** `{$clabe}`\n- **Banco y titular:** ".$this->md($banco).($cobra ? "\n- **Recibe los pagos y factura:** ".$this->md($cobra) : ''),
                'Pon el folio **'.$c->folio.'** en el concepto de cada transferencia y mándanos el comprobante a '.config('cometax.buzon').'.',
                '**Importante:** solo vale una cuenta que llegue en un correo de '.config('cometax.buzon').' con copia a los dos prestadores. Nunca te pediremos pagar a otra cuenta por WhatsApp ni por llamada; si recibes algo así, no pagues y avísanos.',
            ]),
            ['Ver mi contrato', route('client.contracts.show', $c)],
        ));
    }

    /** Aviso interno: plazos que vencen pronto (para decidir renovación o cambios de precio). */
    public function vencimientosInternos(array $contratos): bool
    {
        $lineas = array_map(function (Contract $c) {
            $v = $c->vigencia();

            return "- **{$c->folio}** · ".$this->md($c->client->name).': termina el '.$v['hasta']->format('d/m/Y').' ('.$v['dias_restantes'].' días). Avisar cambios antes del '.$v['aviso_limite']->format('d/m/Y').'.';
        }, $contratos);

        return $this->enviar([config('cometax.buzon')], new CorreoCometax(
            'Contratos que vencen pronto',
            'Plazos por vencer',
            ['Estos plazos terminan en las próximas semanas. Si vas a cambiar precio o condiciones, el aviso al cliente debe salir con al menos 2 semanas de anticipación:', implode("\n", $lineas)],
            ['Ver contratos', route('admin.contracts.index', ['estado' => 'vigente'])],
        ), copias: true);
    }

    // ---------------------------------------------------------------- proyectos

    public function peticionProyectoRecibida(ProjectRequest $r): bool
    {
        $this->enviar([config('cometax.buzon')], new CorreoCometax(
            "Petición de {$r->kindLabel()} · {$r->client->name}",
            'Nueva petición formal',
            [
                '**'.$this->md($r->client->name).'** pidió: **'.$this->md($r->title)."** ({$r->kindLabel()}, prioridad {$r->priority}).",
                '**Objetivo:** '.$this->md($r->objective),
                $r->description ? $this->texto($r->description) : '',
            ],
            ['Revisar', route('admin.project-requests.show', $r)],
            responderA: $r->user?->email,
        ), copias: true);

        return $this->enviar($this->correosCliente($r->client, $r->user?->email), new CorreoCometax(
            "Recibimos tu petición: {$r->title}",
            'Recibimos tu petición',
            [
                'Registramos tu petición **'.$this->md($r->title)."** con el número **#{$r->id}**.",
                'La revisamos y te respondemos con una **ficha de proyecto** (si entra en el cupo de tu plan) o una **orden de servicio** con precio (si es un servicio extra). La firmas en el portal igual que tu contrato. **Ningún trabajo empieza sin esa firma.**',
            ],
            ['Ver mis peticiones', route('client.requests.index')],
        ), copias: false);
    }

    // ----------------------------------------------------------------- reportes

    public function reporteSoluciones(SolutionReport $r, string $pdf, string $periodo, string $nombre): bool
    {
        $s = $r->summary;

        return $this->enviar($r->recipients, new CorreoCometax(
            "Reporte de soluciones · {$periodo}",
            'Lo que resolvimos y entregamos',
            array_filter([
                "Te compartimos el reporte de **{$periodo}**".($r->project ? ' del proyecto **'.$this->md($r->project->name).'**' : '').'.',
                "- **{$s['resueltos']}** problemas resueltos".(isset($s['dias_promedio']) && $s['dias_promedio'] !== null ? " (en promedio en {$s['dias_promedio']} días)" : '')
                    ."\n- **{$s['entregas']}** entregas terminadas\n- **{$s['abiertas']}** pendientes que seguimos atendiendo",
                $r->message ? '> '.$this->md($r->message) : null,
                'El detalle va en el PDF adjunto y también queda en tu portal, en «Mis proyectos → Reportes».',
            ]),
            ['Ver mis reportes', route('client.reports')],
            [[$pdf, $nombre]],
            responderA: $r->sender?->email,
        ));
    }

    // ----------------------------------------------------------------- mensajes

    public function mensaje(ClientMessage $m): bool
    {
        if ($m->sender === 'cometax') {
            return $this->enviar($this->correosCliente($m->client), new CorreoCometax(
                ($m->subject ?: 'Mensaje de CometaX'),
                $m->subject ? $this->md($m->subject) : 'Tienes un mensaje de CometaX',
                [$this->texto($m->body), '— '.$this->md($m->consultant?->name ?? 'CometaX')],
                ['Responder en el portal', route('client.messages')],
            ));
        }

        return $this->enviar([config('cometax.buzon')], new CorreoCometax(
            'Mensaje de '.$m->client->name.($m->subject ? ' · '.$m->subject : ''),
            'Mensaje de '.$this->md($m->client->name),
            [$this->texto($m->body), '— '.$this->md($m->user?->name ?? 'Cliente').' ('.$this->md($m->user?->email ?? '').')'],
            ['Responder en el panel', route('admin.messages.show', $m->client)],
            responderA: $m->user?->email,
        ), copias: true);
    }

    // ----------------------------------------------------------------- términos

    public function terminosNuevos(TermsVersion $t, Client $client): bool
    {
        return $this->enviar($this->correosCliente($client), new CorreoCometax(
            "Actualizamos los Términos y condiciones (v{$t->version})",
            "Términos y condiciones v{$t->version}",
            array_filter([
                "Publicamos la versión **{$t->version}** de los Términos y condiciones. Aplica desde el **".$t->effective_at->format('d/m/Y').'**.',
                $t->summary ? "**Qué cambia:**\n\n".$this->texto($t->summary) : null,
                "- **Precio congelado:** durante tu plazo solo aplican si das tu «Acepto». Si no, sigues con los anteriores hasta renovar.\n- **Mes a mes:** aplican desde el siguiente mes si no cancelas antes; puedes cancelar sin penalización antes de esa fecha.",
                'Puedes revisarlos y dar tu «Acepto» en el portal. Queda registrado con fecha, hora e IP y te llega la confirmación por correo.',
            ]),
            ['Revisar y aceptar', route('client.terms')],
        ));
    }

    public function terminosAceptados(TermsVersion $t, User $user): bool
    {
        return $this->enviar([$user->email], new CorreoCometax(
            "Confirmación: aceptaste los Términos v{$t->version}",
            'Registramos tu «Acepto»',
            [
                $this->md($user->name).", registramos que aceptaste los Términos y condiciones **v{$t->version}** el ".now('America/Mexico_City')->format('d/m/Y \a \l\a\s H:i').'.',
                "Huella del documento aceptado: `{$t->sha256}`",
            ],
        ));
    }

    // ------------------------------------------------------------------ apoyo

    /**
     * Neutraliza Markdown en texto de terceros (nombres, títulos, mensajes): sin esto un
     * «[Paga aquí](https://…)» escrito en un formulario saldría como enlace en un correo
     * legítimo de CometaX. El HTML lo escapa la plantilla.
     */
    private function md(?string $s): string
    {
        $s = str_replace(["\r\n", "\r"], "\n", (string) $s);

        return preg_replace('/([\\\\`*_{}\[\]()#+!|<>~])/', '\\\\$1', $s);
    }

    /** Texto largo de terceros, conservando sus saltos de línea. */
    private function texto(?string $s): string
    {
        return str_replace("\n", "  \n", $this->md($s));
    }

    /** @return array<int, string> */
    public function correosCliente(Client $client, ?string $extra = null): array
    {
        return collect($client->notifiableUsers())->pluck('email')
            ->push($extra)->push($client->contact_email)
            ->filter()->map(fn ($e) => mb_strtolower($e))->unique()->values()->all();
    }

    public function enlaceContrasena(User $user, int $minutos): string
    {
        return URL::temporarySignedRoute('password.client.form', now()->addMinutes($minutos), [
            'user' => $user->id,
            // Cambia al cambiar la contraseña: el enlace sirve una sola vez.
            'v' => substr(hash('sha256', (string) $user->password.$user->email), 0, 16),
        ]);
    }

    private function enviar(array $para, CorreoCometax $correo, bool $copias = true): bool
    {
        $para = array_values(array_filter($para));
        if ($para === []) {
            return false;
        }

        try {
            $m = Mail::to($para);
            if ($copias) {
                $bcc = collect([config('cometax.buzon'), ...config('cometax.copias')])
                    ->filter()->map(fn ($e) => mb_strtolower($e))->diff(array_map('mb_strtolower', $para))->unique()->values()->all();
                if ($bcc) {
                    $m->bcc($bcc);
                }
            }
            $m->send($correo);

            return true;
        } catch (\Throwable $e) {
            Log::error('Fallo al enviar correo', ['asunto' => $correo->asunto, 'exception' => $e]);

            return false;
        }
    }
}
