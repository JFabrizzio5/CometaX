<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** PDF base del contrato, ya firmado por los dos prestadores. */
class ContractTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** Posiciones de campos para escribir los datos del cliente sobre el PDF. */
    public function layoutMap(): ?array
    {
        $file = resource_path('plantillas/'.$this->layout.'.php');

        return $this->layout && is_file($file) ? require $file : null;
    }

    public static function current(): ?self
    {
        return static::where('active', true)->latest('id')->first();
    }
}
