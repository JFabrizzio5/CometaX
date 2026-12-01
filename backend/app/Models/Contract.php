<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Documento que el cliente firma en el portal: el contrato, una ficha de
 * proyecto (en cupo del plan) o una orden de servicio (servicio extra).
 *
 * Ciclo: borrador → enviado → firmado (por el cliente) → vigente (aceptado por
 * CometaX). Rechazado regresa a «enviado» para volver a firmar.
 */
class Contract extends Model
{
    public const KINDS = [
        'contrato' => 'Contrato de prestación de servicios',
        'ficha_proyecto' => 'Ficha de proyecto',
        'orden_servicio' => 'Orden de servicio',
    ];

    public const STATUS = [
        'borrador' => 'Borrador',
        'enviado' => 'Por firmar',
        'firmado' => 'Firmado · en revisión de CometaX',
        'vigente' => 'Vigente',
        'rechazado' => 'Requiere corrección',
        'cancelado' => 'Cancelado',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['otp_hash'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'identity_files' => 'array',
            'signed_at' => 'datetime',
            'otp_sent_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'otp_verified_at' => 'datetime',
            'accepted_at' => 'datetime',
            'sent_at' => 'datetime',
            'viewed_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function projectRequest(): BelongsTo
    {
        return $this->belongsTo(ProjectRequest::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ContractTemplate::class, 'contract_template_id');
    }

    public function termsVersion(): BelongsTo
    {
        return $this->belongsTo(TermsVersion::class);
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signer_user_id');
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(Consultant::class, 'accepted_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ContractEvent::class)->orderBy('id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /** El cliente todavía puede llenar datos y firmar. */
    public function isSignable(): bool
    {
        return in_array($this->status, ['enviado', 'rechazado'], true);
    }

    public function isContract(): bool
    {
        return $this->kind === 'contrato';
    }

    public function dato(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }

    /**
     * Avance hacia «vigente», paso por paso.
     *
     * @return array{pasos: array<int, array{clave: string, etiqueta: string, hecho: bool, fecha: ?Carbon}>, hechos: int, total: int, porcentaje: int, siguiente: ?array}
     */
    public function progreso(): array
    {
        $ev = $this->relationLoaded('events') ? $this->events : $this->events()->get();
        $fecha = fn (string $e) => $ev->where('event', $e)->last()?->created_at;

        $pasos = [['enviado', 'CometaX lo envió', $this->sent_at]];
        $pasos[] = ['abierto', 'El cliente lo abrió', $this->viewed_at];
        if ($this->isContract()) {
            $pasos[] = ['datos', 'Llenó sus datos', $fecha('datos_capturados')];
        }
        $pasos[] = ['documento', 'Leyó el documento completo', $fecha('documento_leido')];
        if ($this->terms_version_id) {
            $pasos[] = ['terminos', 'Leyó los términos completos', $fecha('terminos_leidos')];
        }
        $pasos[] = ['firmado', 'Firmó', $this->signed_at];
        if ($this->isContract()) {
            $pasos[] = ['ine', 'CometaX recibió su INE', $fecha('ine_del_cliente_recibida_por_correo')];
        }
        $pasos[] = ['aceptado', 'CometaX lo aceptó (vigente)', $this->accepted_at];

        // Si se pidió corrección, lo posterior a la firma anterior vuelve a contar desde cero.
        $pasos = array_map(fn ($p) => ['clave' => $p[0], 'etiqueta' => $p[1], 'hecho' => (bool) $p[2], 'fecha' => $p[2]], $pasos);
        if ($this->status === 'rechazado') {
            foreach ($pasos as &$p) {
                if (in_array($p['clave'], ['firmado', 'ine', 'aceptado'], true)) {
                    $p['hecho'] = false;
                }
            }
            unset($p);
        }

        // Un paso posterior cumplido implica los anteriores (p. ej. firmó sin que quedara «abierto»).
        $visto = false;
        for ($i = count($pasos) - 1; $i >= 0; $i--) {
            $visto = $visto || $pasos[$i]['hecho'];
            $pasos[$i]['hecho'] = $pasos[$i]['hecho'] || $visto;
        }

        $hechos = count(array_filter($pasos, fn ($p) => $p['hecho']));

        return [
            'pasos' => $pasos,
            'hechos' => $hechos,
            'total' => count($pasos),
            'porcentaje' => (int) round($hechos / max(1, count($pasos)) * 100),
            'siguiente' => collect($pasos)->firstWhere('hecho', false),
        ];
    }

    /**
     * Vigencia del plan: inicio, fin del plazo forzoso, días que faltan y fecha límite para
     * avisar cambios (2 semanas antes, cláusula Cuarta). Null si no hay plan con fechas.
     */
    public function vigencia(): ?array
    {
        $inicio = $this->dato('plan_inicio');
        $hasta = $this->dato('plan_hasta');
        if (! $inicio || ! $hasta) {
            return null;
        }
        $hoy = Carbon::today('America/Mexico_City');
        $i = Carbon::parse($inicio, 'America/Mexico_City');
        $minimo = Carbon::parse($hasta, 'America/Mexico_City');
        $modalidad = $this->dato('modalidad');

        // Periodo en curso. Precio congelado: al vencer se renueva solo por otros 6 meses
        // (cláusula Cuarta.3), así que se avanza de 6 en 6 hasta el que contiene a hoy.
        $desde = $i->copy();
        $fin = $minimo->copy();
        $renovaciones = 0;
        if ($modalidad === 'congelado') {
            while ($hoy->gt($fin) && $renovaciones < 100) {
                $desde = $fin->copy()->addDay();
                $fin = $desde->copy()->addMonthsNoOverflow(6)->subDay();
                $renovaciones++;
            }
        }

        // Mes a mes ya cumplido el mínimo: sigue por meses (cláusula Cuarta.1); lo que importa
        // es cuándo empieza el siguiente mes, porque el aviso de cancelación va 2 semanas antes.
        $minimoCumplido = $modalidad !== 'congelado' && $hoy->gt($minimo);
        $proximoMes = null;
        if ($minimoCumplido) {
            $proximoMes = $minimo->copy()->addDay();
            while ($proximoMes->lte($hoy)) {
                $proximoMes->addMonthNoOverflow();
            }
        }

        $total = max(1, $desde->diffInDays($fin));
        $limite = ($proximoMes ?? $fin->copy()->addDay())->copy()->subDays(14);

        return [
            'inicio' => $i,
            'hasta' => $fin,
            'minimo_hasta' => $minimo,
            'periodo_inicio' => $desde,
            'renovaciones' => $renovaciones,
            'minimo_cumplido' => $minimoCumplido,
            'proximo_mes' => $proximoMes,
            'modalidad' => $modalidad,
            // Días al fin del periodo (negativo en mes a mes ya cumplido el mínimo).
            'dias_restantes' => (int) $hoy->diffInDays($fin, false),
            'dias_proximo_mes' => $proximoMes ? (int) $hoy->diffInDays($proximoMes, false) : null,
            'porcentaje' => $minimoCumplido ? 100 : (int) min(100, max(0, round($desde->diffInDays($hoy, false) / $total * 100))),
            'aviso_limite' => $limite,
            'empezo' => $hoy->gte($i),
        ];
    }

    /** Token para el QR del contrato completo: sin él, /verificar/contrato no muestra nada. */
    public function tokenVerificacion(): string
    {
        if (! $this->dato('_token_verificacion')) {
            $this->data = array_merge($this->data ?? [], ['_token_verificacion' => Str::random(24)]);
            $this->saveQuietly();
        }

        return $this->dato('_token_verificacion');
    }

    /**
     * Frase que el cliente escribe textualmente en el correo con el que manda su INE:
     * deja por escrito, desde su correo, que leyó el contrato, acepta los términos y
     * entrega su identificación para este folio.
     */
    public function fraseIne(): string
    {
        $t = $this->termsVersion ?? TermsVersion::current();

        return "He leído el contrato {$this->folio}, acepto los Términos y condiciones"
            .($t ? " v{$t->version}" : '')
            ." y envío mi identificación vigente para la contratación del servicio ligado al contrato {$this->folio}"
            .' con '.implode(' y ', config('cometax.prestadores')).' (CometaX).';
    }

    /**
     * Correo ya escrito con el que el cliente manda su INE: un solo lugar para el asunto y el
     * texto, así el botón «Abrir el correo ya escrito» dice lo mismo antes y después de firmar.
     *
     * @return array{asunto: string, cuerpo: string, mailto: string}
     */
    public function correoIne(?string $firmante = null): array
    {
        $asunto = 'INE · '.$this->folio.' · '.$this->dato('cli_nombre', $this->client?->name);
        $cuerpo = $this->fraseIne()."\n\n"
            .'Adjunto copia de mi INE (por ambos lados). Leyenda escrita sobre la copia: «Copia exclusiva para el contrato CometaX núm. '
            .$this->folio.' — fecha '.now('America/Mexico_City')->format('d/m/Y')."».\n\n"
            .implode("\n", array_filter([$firmante ?: $this->signer_name ?: $this->dato('cli_firmante'), $this->dato('cli_cargo'), $this->dato('cli_nombre')]));

        return [
            'asunto' => $asunto,
            'cuerpo' => $cuerpo,
            'mailto' => 'mailto:'.config('cometax.buzon').'?subject='.rawurlencode($asunto).'&body='.rawurlencode($cuerpo),
        ];
    }

    public function urlVerificacion(): string
    {
        return route('verify.contract', ['folio' => $this->folio, 't' => $this->tokenVerificacion()]);
    }

    /** Hash del ejemplar más reciente: final si ya se aceptó; si no, el firmado. */
    public function currentSha256(): ?string
    {
        return $this->final_sha256 ?? $this->signed_sha256 ?? $this->uploaded_pdf_sha256;
    }
}
