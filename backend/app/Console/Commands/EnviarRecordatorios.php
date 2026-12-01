<?php

namespace App\Console\Commands;

use App\Models\Contract;
use App\Services\Correos;
use App\Services\Firma\Bitacora;
use Illuminate\Console\Command;

/**
 * Recordatorios diarios:
 * - al cliente, si un documento lleva días sin firmarse o sin su INE (cada N días, máximo M);
 * - a CometaX, los plazos que terminan pronto (una vez por contrato y fecha de fin).
 */
class EnviarRecordatorios extends Command
{
    protected $signature = 'cometax:recordatorios {--simular : Muestra qué enviaría sin mandar nada}';

    protected $description = 'Recuerda a los clientes lo que les falta para firmar y avisa a CometaX de plazos por vencer';

    public function handle(Correos $correos, Bitacora $bitacora): int
    {
        $cfg = config('cometax.recordatorios');
        if (! $cfg['activos']) {
            $this->info('Recordatorios apagados (COMETAX_RECORDATORIOS=false).');

            return self::SUCCESS;
        }
        $simular = (bool) $this->option('simular');
        $enviados = 0;

        $pendientes = Contract::with('client', 'events')->whereIn('status', ['enviado', 'rechazado', 'firmado'])->get();
        foreach ($pendientes as $c) {
            $tipo = $c->status === 'firmado' ? 'ine' : 'firma';
            if ($tipo === 'ine' && (! $c->isContract() || $c->events->contains('event', 'ine_del_cliente_recibida_por_correo'))) {
                continue; // fichas y órdenes no llevan INE; o ya llegó: lo que sigue es de CometaX
            }
            $desde = $tipo === 'ine' ? $c->signed_at : $c->sent_at;
            if (! $desde || $desde->gt(now()->subDays($cfg['cada_dias']))) {
                continue;
            }
            $previos = $c->events->where('event', 'recordatorio_enviado')->filter(fn ($e) => ($e->details['tipo'] ?? '') === $tipo && ($e->details['automatico'] ?? false));
            if ($previos->count() >= $cfg['maximo'] || ($previos->last() && $previos->last()->created_at->gt(now()->subDays($cfg['cada_dias'])))) {
                continue;
            }

            $this->line("{$c->folio} · {$c->client->name} · recordatorio de {$tipo}");
            if (! $simular) {
                $ok = $correos->recordatorio($c, $tipo);
                $bitacora->registrar($c, 'recordatorio_enviado', null, ['tipo' => $tipo, 'automatico' => true, 'correo' => $ok], null, 'sistema');
                $enviados++;
            }
        }

        // Plazos por vencer: aviso interno, una vez por contrato y fecha de fin.
        $porVencer = Contract::with('client', 'events')->where('status', 'vigente')->get()->filter(function (Contract $c) use ($cfg) {
            $v = $c->vigencia();

            return $v && $v['dias_restantes'] >= 0 && $v['dias_restantes'] <= $cfg['vencimiento_dias']
                && ! $c->events->contains(fn ($e) => $e->event === 'aviso_interno_vencimiento' && ($e->details['hasta'] ?? null) === $v['hasta']->toDateString());
        })->values();

        if ($porVencer->isNotEmpty()) {
            $this->line('Plazos por vencer: '.$porVencer->pluck('folio')->implode(', '));
            if (! $simular && $correos->vencimientosInternos($porVencer->all())) {
                foreach ($porVencer as $c) {
                    $bitacora->registrar($c, 'aviso_interno_vencimiento', null, ['hasta' => $c->vigencia()['hasta']->toDateString()], null, 'sistema');
                }
            }
        }

        $this->info($simular ? 'Simulación: no se envió nada.' : "Listo: {$enviados} recordatorio(s) al cliente.");

        return self::SUCCESS;
    }
}
