<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TermsVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_at' => 'date', 'published_at' => 'datetime'];
    }

    public function acceptances(): HasMany
    {
        return $this->hasMany(TermsAcceptance::class);
    }

    public static function current(): ?self
    {
        return static::whereNotNull('published_at')->latest('published_at')->latest('id')->first();
    }

    public function acceptedBy(Client $client): ?TermsAcceptance
    {
        return $this->acceptances()->where('client_id', $client->id)->first();
    }
}
