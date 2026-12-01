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
                "Hola {$lead->name}, gracias por escribirnos. Revisamos cada solicitud a mano y te contestamos a este correo en un máximo de **2 días hábiles**.",
                'Si la aprobamos, te llega un enlace para crear tu contraseña. Desde el portal llenas tus datos y firmas tu contrato en línea, sin imprimir nada.',
                'Si necesitas agregar algo, responde a este correo.',
            ],
        ), copias: false);

        $this->enviar([config('cometax.buzon')], new CorreoCometax(
            'Nueva solicitud de cuenta · '.($lead->company ?: $lead->name),
            'Nueva solicitud de cuenta',
            [
                "**{$lead->name}**".($lead->company ? " · {$lead->company}" : '')." · {$lead->email}".($lead->phone ? " · {$lead->phone}" : ''),
                'Le interesa: **'.($lead->interest ?: 'no lo dijo').'**',
                e((string) $lead->message),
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
                "Hola {$user->name}, aprobamos tu solicitud. Crea tu contraseña con el botón (el enlace vence en 7 días).",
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
                "Hola {$lead->name}, gracias por tu interés. Por ahora no podemos abrir una cuenta para esta solicitud.",
                $motivo ? e($motivo) : null,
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
                "Te enviamos **{$c->title}** (folio **{$c->folio}**). Te adjuntamos el documento y los **Términos y condiciones vigentes** para que los tengas a la mano. Se firma en el portal:",
                $esContrato
                    ? "1. **Tus datos:** llenas solo lo que te toca (razón social, RFC, domicilio, quién firma, facturación).\n2. **Revisas** el contrato ya con tus datos y los Términos y condiciones.\n3. **Lees los términos** hasta el final y **firmas** con el mouse, el trackpad o el dedo (o subes el PDF firmado), confirmando con un código que te llega a este correo.\n4. **Nos mandas copia de tu INE** por correo a ".config('cometax.buzon')." con el asunto «INE · {$c->folio}». No se sube al portal."
                    : "1. **Revisas** la ficha: objetivo, entregables, lo que queda fuera, fechas y precio.\n2. **Firmas** con el mouse, el trackpad o el dedo (o subes el PDF firmado).\n3. **Confirmas** con un código que te llega a este correo.",
                'Al terminar te llega el PDF firmado. CometaX lo revisa y te envía el ejemplar final aceptado.',
                $c->dato('_mensaje') ? '> '.e($c->dato('_mensaje')) : null,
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
                "Escribe este código en el portal para firmar **{$c->title}** ({$c->folio}):",
                "<div style=\"font-size:28px;font-weight:700;letter-spacing:8px;text-align:center;padding:12px 0;\">{$codigo}</div>",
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
                "{$c->signer_name}, firmaste **{$c->title}** el ".$c->signed_at->timezone('America/Mexico_City')->format('d/m/Y \a \l\a\s H:i').' (hora de la Ciudad de México). Te adjuntamos el ejemplar firmado.',
                $c->kind === 'contrato'
                    ? 'Solo falta que nos mandes **copia de tu INE** a '.config('cometax.buzon')." con el asunto «INE · {$c->folio}» y la leyenda «Copia exclusiva para el contrato CometaX núm. {$c->folio}», si aún no lo haces. Al recibirla lo aceptamos, te mandamos las INE de los prestadores y te llega el **ejemplar final**."
                    : 'CometaX lo revisa y, al aceptarlo, te llega el **ejemplar final**. Mientras tanto no hace falta que hagas nada más.',
                "**Huellas para verificar** (guárdalas: con ellas se comprueba que el documento no cambió):\n\n- Documento firmado: `{$c->signed_sha256}`\n- Último registro de la bitácora: `{$ultimoHash}`",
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
                "CometaX aceptó **{$c->title}** (folio **{$c->folio}**). Te adjuntamos el **ejemplar final**, firmado por las dos partes, sellado digitalmente y con los Términos y condiciones como Anexo G."
                    .($idsPrestadores ? ' También va el **Anexo H**: el frente de la INE de los dos prestadores con la leyenda de este contrato.' : ''),
                "**Huellas del ejemplar final:**\n\n- Documento: `{$c->final_sha256}`\n- Último registro de la bitácora: `{$ultimoHash}`",
                'Cualquier persona puede comprobar su autenticidad en '.route('verify.show').' subiendo el PDF o con el código impreso en cada hoja.',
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
                "Revisamos **{$c->title}** y antes de aceptarlo hace falta corregir algo:",
                '> '.e((string) $c->rejected_reason),
                'Entra al portal, corrige y vuelve a firmar. La firma anterior queda registrada en la bitácora pero sin efecto.',
            ],
            ['Corregir y firmar', route('client.contracts.show', $c)],
        ));
    }

    // ---------------------------------------------------------------- proyectos

    public function peticionProyectoRecibida(ProjectRequest $r): bool
    {
        $this->enviar([config('cometax.buzon')], new CorreoCometax(
            "Petición de {$r->kindLabel()} · {$r->client->name}",
            'Nueva petición formal',
            [
                "**{$r->client->name}** pidió: **{$r->title}** ({$r->kindLabel()}, prioridad {$r->priority}).",
                '**Objetivo:** '.e($r->objective),
                $r->description ? e($r->description) : '',
            ],
            ['Revisar', route('admin.project-requests.show', $r)],
            responderA: $r->user?->email,
        ), copias: true);

        return $this->enviar($this->correosCliente($r->client, $r->user?->email), new CorreoCometax(
            "Recibimos tu petición: {$r->title}",
            'Recibimos tu petición',
            [
                "Registramos tu petición **{$r->title}** con el número **#{$r->id}**.",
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
                "Te compartimos el reporte de **{$periodo}**".($r->project ? " del proyecto **{$r->project->name}**" : '').'.',
                "- **{$s['resueltos']}** problemas resueltos".(isset($s['dias_promedio']) && $s['dias_promedio'] !== null ? " (en promedio en {$s['dias_promedio']} días)" : '')
                    ."\n- **{$s['entregas']}** entregas terminadas\n- **{$s['abiertas']}** pendientes que seguimos atendiendo",
                $r->message ? '> '.e($r->message) : null,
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
                $m->subject ?: 'Tienes un mensaje de CometaX',
                [nl2br(e($m->body)), '— '.($m->consultant?->name ?? 'CometaX')],
                ['Responder en el portal', route('client.messages')],
            ));
        }

        return $this->enviar([config('cometax.buzon')], new CorreoCometax(
            'Mensaje de '.$m->client->name.($m->subject ? ' · '.$m->subject : ''),
            'Mensaje de '.$m->client->name,
            [nl2br(e($m->body)), '— '.($m->user?->name ?? 'Cliente').' ('.($m->user?->email ?? '').')'],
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
                $t->summary ? "**Qué cambia:**\n\n".e($t->summary) : null,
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
                "{$user->name}, registramos que aceptaste los Términos y condiciones **v{$t->version}** el ".now('America/Mexico_City')->format('d/m/Y \a \l\a\s H:i').'.',
                "Huella del documento aceptado: `{$t->sha256}`",
            ],
        ));
    }

    // ------------------------------------------------------------------ apoyo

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
