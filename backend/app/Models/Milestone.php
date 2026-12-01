<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'project_id', 'phase', 'label', 'description', 'sort_order', 'status',
    'starts_on', 'due_on', 'hours_budgeted', 'completed_at',
])]
class Milestone extends Model
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'due_on' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    /** La fecha de entrega se pone sola al marcarlo terminado y se limpia si se reabre. */
    protected static function booted(): void
    {
        static::saving(function (Milestone $m) {
            if ($m->isDirty('status')) {
                $m->completed_at = $m->status === 'done' ? ($m->completed_at ?? now()) : null;
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProjectActivity::class)->latest('occurred_at');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /**
     * Horas realmente registradas contra el hito (medidas + reconstruidas).
     */
    public function hoursLogged(): float
    {
        return (float) $this->timeEntries()->sum('hours');
    }
}
