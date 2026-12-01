<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Petición formal del cliente para un proyecto, módulo, servicio extra o cambio. */
class ProjectRequest extends Model
{
    public const KINDS = [
        'proyecto' => 'Proyecto nuevo',
        'modulo' => 'Módulo para un sistema existente',
        'cambio' => 'Cambio a algo ya entregado',
        'servicio_extra' => 'Servicio extra (IA, landing, consultoría)',
    ];

    public const STATUS = [
        'enviada' => 'Recibida',
        'en_revision' => 'En revisión',
        'cotizada' => 'Ficha lista para firmar',
        'aceptada' => 'Aprobada',
        'rechazada' => 'No procede',
        'cancelada' => 'Cancelada',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['wanted_by' => 'date'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }
}
