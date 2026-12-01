<?php

namespace App\Console\Commands;

use App\Services\Firma\SelloCometax;
use Illuminate\Console\Command;

class GenerarCertificadoSello extends Command
{
    protected $signature = 'cometax:certificado {--forzar : Reemplaza el certificado existente}';

    protected $description = 'Genera el certificado con el que CometaX sella digitalmente los PDF firmados';

    public function handle(SelloCometax $sello): int
    {
        if ($sello->disponible() && ! $this->option('forzar')) {
            $this->warn('Ya existe un certificado. Reemplazarlo hace que los PDF nuevos lleven otro sello;');
            $this->warn('los anteriores siguen verificándose por su huella. Usa --forzar si de verdad quieres cambiarlo.');
            $this->line('Huella actual: '.$sello->huella());

            return self::FAILURE;
        }

        $sello->generar((string) config('cometax.firma.llave_password'));
        $this->info('Certificado generado en storage/app/private/'.config('cometax.firma.certificado'));
        $this->line('Huella SHA-256: '.$sello->huella());
        $this->line('Respáldalo fuera del servidor: si se pierde, los PDF viejos siguen válidos pero ya no podrás sellar con la misma identidad.');

        return self::SUCCESS;
    }
}
