<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'company', 'email', 'phone', 'source', 'interest', 'message', 'plan_id', 'status', 'notes',
    'privacy_accepted_at', 'ip', 'user_agent', 'client_id', 'reviewed_by', 'reviewed_at',
])]
class Lead extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['privacy_accepted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Consultant::class, 'reviewed_by');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(PlanWaitlistEntry::class);
    }
}
