<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /** Hash del ejemplar más reciente: final si ya se aceptó; si no, el firmado. */
    public function currentSha256(): ?string
    {
        return $this->final_sha256 ?? $this->signed_sha256 ?? $this->uploaded_pdf_sha256;
    }
}
