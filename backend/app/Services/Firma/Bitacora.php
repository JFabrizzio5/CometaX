<?php

namespace App\Services\Firma;

use App\Models\Consultant;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bitácora encadenada de cada documento firmable.
 *
 * Cada evento guarda el hash del anterior y su propio hash (SHA-256 sobre el
 * evento completo en forma canónica). Si alguien edita, borra o intercala un
 * renglón en la base, verificar() lo detecta en ese punto. El último hash viaja
 * por correo al cliente y al buzón de CometaX: esa copia fuera del sistema es la
 * que impide rehacer la cadena completa sin que se note.
 */
class Bitacora
{
    public function registrar(
        Contract $contract,
        string $event,
        ?Model $actor = null,
        array $details = [],
        ?Request $request = null,
        ?string $actorType = null,
    ): ContractEvent {
        $request ??= request();

        return DB::transaction(function () use ($contract, $event, $actor, $details, $request, $actorType) {
            $prev = ContractEvent::where('contract_id', $contract->id)->lockForUpdate()->latest('id')->first();

            $row = [
                'contract_id' => $contract->id,
                'event' => $event,
                'actor_type' => $actorType ?? $this->tipoDeActor($actor),
                'actor_id' => $actor?->getKey(),
                'actor_name' => $actor?->name ?? null,
                'ip' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
                'details' => $details ?: null,
                'prev_hash' => $prev?->hash,
                'created_at' => Carbon::now()->format('Y-m-d H:i:s'),
            ];
            $row['hash'] = self::hash($row);

            return ContractEvent::create($row);
        });
    }

    /**
     * Recorre la cadena. Devuelve ['ok' => bool, 'eventos' => n, 'roto_en' => id|null, 'ultimo' => hash].
     */
    public function verificar(Contract $contract): array
    {
        $prev = null;
        $eventos = $contract->events()->get();

        foreach ($eventos as $e) {
            $row = [
                'contract_id' => $e->contract_id,
                'event' => $e->event,
                'actor_type' => $e->actor_type,
                'actor_id' => $e->actor_id,
                'actor_name' => $e->actor_name,
                'ip' => $e->ip,
                'user_agent' => $e->user_agent,
                'details' => $e->details,
                'prev_hash' => $e->prev_hash,
                'created_at' => $e->created_at->format('Y-m-d H:i:s'),
            ];

            if ($e->prev_hash !== $prev || ! hash_equals($e->hash, self::hash($row))) {
                return ['ok' => false, 'eventos' => $eventos->count(), 'roto_en' => $e->id, 'ultimo' => $eventos->last()?->hash];
            }
            $prev = $e->hash;
        }

        return ['ok' => true, 'eventos' => $eventos->count(), 'roto_en' => null, 'ultimo' => $prev];
    }

    public static function hash(array $row): string
    {
        return hash('sha256', json_encode(self::canonico($row), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Ordena llaves en todos los niveles: MySQL reordena el JSON al guardarlo. */
    private static function canonico(mixed $v): mixed
    {
        if (! is_array($v)) {
            return is_float($v) ? (string) $v : $v;
        }
        if (! array_is_list($v)) {
            ksort($v);
        }

        return array_map([self::class, 'canonico'], $v);
    }

    private function tipoDeActor(?Model $actor): string
    {
        return match (true) {
            $actor instanceof Consultant => 'cometax',
            $actor instanceof User => 'cliente',
            default => 'sistema',
        };
    }
}
