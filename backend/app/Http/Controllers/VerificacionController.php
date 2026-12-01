<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Services\Firma\Bitacora;
use App\Services\Firma\SelloCometax;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Página pública para comprobar un documento: por archivo (huella SHA-256
 * exacta) o por el código impreso al pie de cada hoja. No muestra datos
 * sensibles: solo lo necesario para saber si el papel que se tiene enfrente es
 * el que se firmó.
 */
class VerificacionController extends Controller
{
    public function show(Request $request, Bitacora $bitacora, SelloCometax $sello): View
    {
        $folio = Str::upper(trim((string) $request->query('folio')));
        $codigo = Str::upper(trim((string) $request->query('codigo')));
        $resultado = null;

        if ($folio !== '' && $codigo !== '') {
            $c = Contract::where('folio', $folio)->first();
            $hoja = null;
            $ejemplar = null;
            foreach (['final' => '_codigos_final', 'firmado' => '_codigos_firmado'] as $tipo => $k) {
                $codigos = (array) $c?->dato($k, []);
                $n = array_search($codigo, $codigos, true);
                if ($n !== false) {
                    [$hoja, $ejemplar] = [(int) $n, $tipo];
                    $total = count($codigos);
                    break;
                }
            }

            $resultado = $hoja
                ? ['ok' => true, 'modo' => 'codigo', 'titulo' => "Hoja {$hoja} de {$total} auténtica", 'contract' => $c, 'ejemplar' => $ejemplar, 'cadena' => $bitacora->verificar($c)]
                : ['ok' => false, 'modo' => 'codigo', 'titulo' => 'El código no corresponde a ese folio', 'detalle' => 'La hoja no es parte de un ejemplar emitido por CometaX, o el folio o el código están mal escritos.'];
        }

        return view('verify', [
            'resultado' => $resultado,
            'folio' => $folio,
            'codigo' => $codigo,
            'huellaSello' => $sello->huella(),
        ]);
    }

    /** QR del contrato completo: estado, anexos, huellas y bitácora. Requiere el token del QR. */
    public function contract(Request $request, Bitacora $bitacora, SelloCometax $sello, string $folio): View
    {
        $c = Contract::where('folio', Str::upper($folio))->first();
        $ok = $c && $c->dato('_token_verificacion') && hash_equals((string) $c->dato('_token_verificacion'), (string) $request->query('t'));

        return view('verify-contract', [
            'c' => $ok ? $c->load('termsVersion') : null,
            'cadena' => $ok ? $bitacora->verificar($c) : null,
            'huellaSello' => $sello->huella(),
        ]);
    }

    public function check(Request $request, Bitacora $bitacora, SelloCometax $sello): View
    {
        $request->validate(['archivo' => ['required', 'file', 'mimes:pdf', 'max:30720']], ['archivo.required' => 'Elige el PDF que quieres comprobar.']);
        $sha = hash_file('sha256', $request->file('archivo')->getRealPath());

        $c = Contract::where('final_sha256', $sha)->orWhere('signed_sha256', $sha)->orWhere('uploaded_pdf_sha256', $sha)->first();

        // El documento enviado para revisar es el mismo para todos los clientes de esa plantilla:
        // se reconoce, pero no se muestra de quién es ni prueba ninguna firma.
        if (! $c && Contract::where('source_sha256', $sha)->exists()) {
            return view('verify', ['resultado' => ['ok' => false, 'modo' => 'archivo', 'sha' => $sha,
                'titulo' => 'Es el documento sin firmar que CometaX envía para revisión',
                'detalle' => 'Este archivo no tiene la firma de ningún cliente, así que no acredita ningún contrato. Sube el ejemplar firmado o el final.'],
                'folio' => '', 'codigo' => '', 'huellaSello' => $sello->huella()]);
        }

        $tipo = match (true) {
            $c === null => null,
            $c->final_sha256 === $sha => 'Ejemplar final (firmado por el cliente y aceptado por CometaX)',
            $c->signed_sha256 === $sha => 'Ejemplar firmado por el cliente'.($c->final_sha256 ? ' (ya existe un ejemplar final posterior)' : ''),
            $c->uploaded_pdf_sha256 === $sha => 'PDF firmado que subió el cliente',
            default => 'Documento tal como se envió al cliente, todavía sin su firma',
        };

        $resultado = $c
            ? ['ok' => true, 'modo' => 'archivo', 'titulo' => 'Documento auténtico y sin cambios', 'contract' => $c, 'tipo' => $tipo, 'sha' => $sha, 'cadena' => $bitacora->verificar($c)]
            : ['ok' => false, 'modo' => 'archivo', 'titulo' => 'Este archivo no coincide con ningún documento emitido', 'sha' => $sha,
                'detalle' => 'Si es un contrato de CometaX, el archivo fue modificado (aunque sea una hoja, una letra o al reimprimirlo). Compara los códigos de hoja uno por uno para ubicar cuál cambió.'];

        return view('verify', ['resultado' => $resultado, 'folio' => '', 'codigo' => '', 'huellaSello' => $sello->huella()]);
    }
}
