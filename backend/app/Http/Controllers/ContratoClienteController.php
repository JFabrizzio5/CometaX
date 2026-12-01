<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\TermsVersion;
use App\Services\Firma\Contratacion;
use App\Services\Firma\EjemploIne;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contratos, fichas y órdenes de servicio en el portal: el cliente llena sus
 * datos, revisa el PDF con esos datos y firma (trazo o PDF subido) confirmando
 * con un código que le llega al correo.
 */
class ContratoClienteController extends Controller
{
    public function __construct(private Contratacion $flujo) {}

    public function index(): View
    {
        $client = auth()->user()->client;

        return view('client.contracts', [
            'contracts' => $client->contracts()->where('status', '!=', 'borrador')->latest()->get(),
            'documents' => $client->documents()->latest()->get(),
        ]);
    }

    public function show(Request $request, Contract $contract): View
    {
        $this->autorizar($contract);
        $user = auth()->user();
        $this->flujo->registrarVista($contract, $user);

        $terms = $contract->termsVersion ?? TermsVersion::current();
        // Orden: primero los términos, luego los datos, la revisión del documento y la firma.
        $pasos = ($terms ? ['terminos' => 'Lee los términos'] : [])
            + ($contract->isContract() ? ['datos' => 'Tus datos'] : [])
            + ['revisar' => 'Revisa el documento']
            + ['firmar' => 'Firma'];
        $faltantes = $contract->isContract() ? $this->faltantes($contract) : [];
        $terminosOk = ! $terms || $this->terminosLeidos($contract);
        $documentoOk = $this->documentoLeido($contract);

        // Hasta dónde puede avanzar: no se salta ningún paso.
        $alcanzables = array_keys(array_filter([
            'terminos' => (bool) $terms,
            'datos' => $contract->isContract() && $terminosOk,
            'revisar' => $terminosOk && ! $faltantes,
            'firmar' => $terminosOk && ! $faltantes && $documentoOk,
        ]));
        $paso = $request->query('paso');
        if (! in_array($paso, $alcanzables, true)) {
            $paso = ! $terminosOk ? 'terminos' : ($faltantes ? 'datos' : 'revisar');
        }

        return view('client.contract-show', [
            'contract' => $contract->load('termsVersion', 'events'),
            'pasos' => $pasos,
            'paso' => $paso,
            'alcanzables' => $alcanzables,
            'faltantes' => $faltantes,
            'terms' => $terms,
            'terminosLeidos' => $terminosOk,
            'documentoLeido' => $documentoOk,
            'puedeFirmar' => $user->role === 'admin',
            'bloqueados' => $contract->dato('_bloqueados', []),
            'planes' => config('cometax.planes'),
        ]);
    }

    public function saveData(Request $request, Contract $contract): RedirectResponse
    {
        $this->autorizar($contract);
        abort_unless($contract->isContract() && $contract->isSignable(), 403);
        if ($this->faltanTerminos($contract)) {
            return redirect()->route('client.contracts.show', [$contract, 'paso' => 'terminos'])->withErrors(['terminos' => 'Primero lee los términos y condiciones hasta el final.']);
        }

        // Lo pactado por CometaX llega deshabilitado en el formulario: se toma de lo guardado.
        $request->merge(array_intersect_key($contract->data ?? [], array_flip($contract->dato('_bloqueados', []))));

        $plan = in_array($request->input('contrata', $contract->dato('contrata')), ['plan', 'ambos'], true);
        $extra = in_array($request->input('contrata', $contract->dato('contrata')), ['extra', 'ambos'], true);
        $factura = $request->input('factura') === 'si';

        $reglas = [
            'cli_tipo' => ['required', Rule::in(['moral', 'fisica'])],
            'cli_nombre' => ['required', 'string', 'max:200'],
            'cli_rfc' => ['required', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/i'],
            'cli_domicilio' => ['required', 'string', 'max:300'],
            'cli_firmante' => ['required', 'string', 'max:150'],
            'cli_cargo' => ['required', 'string', 'max:100'],
            'cli_id_tipo' => ['required', Rule::in(['ine', 'pasaporte'])],
            'cli_id_numero' => ['required', 'string', 'max:20', $request->input('cli_id_tipo') === 'pasaporte' ? 'regex:/^[A-Z0-9]{6,12}$/i' : 'regex:/^[A-Z]{6}\d{8}[HMX]\d{3}$/i'],
            'cli_escritura' => ['nullable', 'string', 'max:60'],
            'cli_escritura_fecha' => ['nullable', 'date'],
            'cli_notario' => ['nullable', 'string', 'max:100'],
            'cli_poder' => ['nullable', 'string', 'max:100'],
            'cli_correo' => ['required', 'email', 'max:150'],
            'cli_emergencia' => ['nullable', 'string', 'max:150'],
            'contrata' => ['required', Rule::in(['plan', 'extra', 'ambos'])],
            'plan' => [Rule::requiredIf($plan), 'nullable', Rule::in(array_keys(config('cometax.planes')))],
            'modalidad' => [Rule::requiredIf($plan), 'nullable', Rule::in(['congelado', 'mesames'])],
            'pago' => [Rule::requiredIf($plan), 'nullable', Rule::in(['prepago', '30'])],
            'plan_inicio' => [Rule::requiredIf($plan), 'nullable', 'date'],
            'plan_dia_pago' => [Rule::requiredIf($plan), 'nullable', 'integer', 'between:1,28'],
            'plan_adelantadas' => ['nullable', 'string', 'max:60'],
            'extra_servicio' => [Rule::requiredIf($extra), 'nullable', 'string', 'max:200'],
            'factura' => ['required', Rule::in(['si', 'no'])],
            'fac_regimen' => [Rule::requiredIf($factura), 'nullable', 'string', 'max:100'],
            'fac_cp' => [Rule::requiredIf($factura), 'nullable', 'digits:5'],
            'fac_uso' => [Rule::requiredIf($factura), 'nullable', 'string', 'max:100'],
            'fac_correo' => [Rule::requiredIf($factura), 'nullable', 'email', 'max:150'],
            'portafolio' => ['required', Rule::in(['si', 'no'])],
            'priv_nombre' => ['required', 'string', 'max:150'],
            'priv_correo' => ['required', 'email', 'max:150'],
            'priv_whatsapp' => ['nullable', 'string', 'max:30'],
            'sensibles' => ['required', Rule::in(['si', 'no', 'nosabe'])],
        ];
        $op = fn (string $campo) => Rule::in(array_map('strval', array_keys(config("cometax.opciones_anexos.{$campo}"))));
        foreach (range(1, 5) as $n) {
            foreach (['nombre' => 120, 'puesto' => 80, 'correo' => 150, 'whatsapp' => 30] as $k => $max) {
                $reglas["d{$n}_{$k}"] = ['nullable', 'string', 'max:'.$max];
            }
            $reglas["d{$n}_autoriza"] = ['nullable', $op('autoriza')];
            foreach (['proyecto' => 120, 'objetivo' => 250] as $k => $max) {
                $reglas["i{$n}_{$k}"] = ['nullable', 'string', 'max:'.$max];
            }
            $reglas["i{$n}_prioridad"] = ['nullable', $op('prioridad')];
            $reglas["i{$n}_estado"] = ['nullable', $op('estado')];
        }
        foreach (range(1, 6) as $n) {
            foreach (['nombre' => 80, 'funcion' => 150, 'tecnologia' => 80, 'hosting' => 80] as $k => $max) {
                $reglas["e{$n}_{$k}"] = ['nullable', 'string', 'max:'.$max];
            }
            $reglas["e{$n}_entornos"] = ['nullable', $op('entornos')];
            $reglas["e{$n}_criticidad"] = ['nullable', $op('criticidad')];
        }

        // Anexos D e I (solo con plan): al menos un contacto autorizado y un proyecto, salvo que
        // el cliente marque «Omitir por ahora» (salen cancelados y se mandan después por correo).
        $pideAnexos = $plan && ! $request->boolean('omitir_anexos');
        $reglas['omitir_anexos'] = ['nullable', 'boolean'];
        foreach (['d1_nombre', 'd1_correo', 'd1_autoriza', 'i1_proyecto', 'i1_objetivo'] as $k) {
            array_unshift($reglas[$k], Rule::requiredIf($pideAnexos));
        }
        $reglas['d1_correo'][] = 'email';

        $datos = $request->validate($reglas, [
            'cli_rfc.regex' => 'El RFC no tiene un formato válido (12 caracteres para empresa, 13 para persona física).',
            'cli_id_numero.regex' => $request->input('cli_id_tipo') === 'pasaporte'
                ? 'El número de pasaporte no tiene un formato válido.'
                : 'La clave de elector tiene 18 caracteres: 6 letras, 8 números, H o M y 3 números (viene en el frente de tu INE).',
            'required' => 'Falta este dato: :attribute.',
            'required_if' => 'Falta este dato: :attribute.',
            'email' => 'Escribe un correo válido en «:attribute».',
        ], $this->nombres());

        // Lo que CometaX ya pactó no lo cambia el cliente.
        foreach ($contract->dato('_bloqueados', []) as $k) {
            unset($datos[$k]);
        }
        $datos['cli_rfc'] = mb_strtoupper($datos['cli_rfc']);
        // Tribunales: fijos, se ignore lo que venga en la petición.
        $datos['jurisdiccion'] = config('cometax.jurisdiccion');
        $datos['_omitio_anexos'] = $plan && $request->boolean('omitir_anexos');
        unset($datos['omitir_anexos']);
        if ($datos['_omitio_anexos']) {
            // Lo que hubiera en los renglones se descarta: en el contrato salen cancelados.
            foreach (array_keys($datos) as $k) {
                if (preg_match('/^[dei]\d_/', $k)) {
                    $datos[$k] = null;
                }
            }
        }

        // En el contrato la identificación va como «tipo y número».
        $datos['cli_id_numero'] = mb_strtoupper(preg_replace('/\s+/', '', $datos['cli_id_numero']));
        $datos['cli_id'] = $datos['cli_id_tipo'] === 'ine'
            ? 'INE · clave de elector '.$datos['cli_id_numero']
            : 'Pasaporte '.$datos['cli_id_numero'];

        // Mensualidad y plazo forzoso salen del catálogo si CometaX no los fijó.
        $todo = array_merge($contract->data ?? [], $datos);
        if (in_array($todo['contrata'] ?? '', ['plan', 'ambos'], true) && ! empty($todo['plan']) && ! empty($todo['modalidad'])) {
            if (! in_array('plan_mensualidad', $contract->dato('_bloqueados', []), true) && $contract->dato('moneda', 'MXN') === 'MXN') {
                $datos['plan_mensualidad'] = config("cometax.planes.{$todo['plan']}.{$todo['modalidad']}");
            }
            if (! in_array('plan_hasta', $contract->dato('_bloqueados', []), true) && ! empty($todo['plan_inicio'])) {
                $meses = $todo['modalidad'] === 'congelado' ? 6 : 3;
                $datos['plan_hasta'] = Carbon::parse($todo['plan_inicio'])->addMonthsNoOverflow($meses)->subDay()->toDateString();
            }
        }

        $this->flujo->guardarDatos($contract, auth()->user(), $datos);

        return redirect()->route('client.contracts.show', [$contract, 'paso' => 'revisar'])
            ->with('status', 'Datos guardados. Revisa el contrato ya con tus datos.');
    }

    public function preview(Request $request, Contract $contract): Response
    {
        $this->autorizar($contract);
        $paraFirmar = $request->query('modo') === 'firmar';

        return response($this->flujo->vistaPrevia($contract, auth()->user(), $paraFirmar), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($paraFirmar ? 'attachment' : 'inline').'; filename="'.$contract->folio.($paraFirmar ? '-para-firmar' : '-vista-previa').'.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** El cliente llegó a la última hoja del documento en el lector: queda en la bitácora. */
    public function documentRead(Request $request, Contract $contract): RedirectResponse
    {
        $this->autorizar($contract);
        abort_unless($contract->isSignable(), 403);
        abort_if($this->faltanTerminos($contract), 403, 'Primero lee los términos y condiciones.');
        $data = $request->validate([
            'segundos' => ['required', 'integer', 'min:1'],
            'paginas' => ['required', 'integer', 'min:1'],
            'lei_documento' => ['accepted'],
        ], ['segundos.required' => 'Desplázate hasta la última hoja del documento para continuar.']);

        $this->flujo->registrarLecturaDocumento($contract, auth()->user(), (int) $data['segundos'], (int) $data['paginas']);

        return redirect()->route('client.contracts.show', [$contract, 'paso' => 'firmar']);
    }

    /** El cliente llegó al final de los términos en el lector: queda en la bitácora. */
    public function termsRead(Request $request, Contract $contract): RedirectResponse
    {
        $this->autorizar($contract);
        abort_unless($contract->isSignable(), 403);
        $terms = $contract->termsVersion ?? TermsVersion::current();
        abort_unless($terms, 404);

        $data = $request->validate([
            'segundos' => ['required', 'integer', 'min:1'],
            'paginas' => ['required', 'integer', 'min:1'],
            'lei_terminos' => ['accepted'],
        ], [
            'segundos.required' => 'Desplázate hasta el final de los términos para continuar.',
            'lei_terminos.accepted' => 'Confirma que leíste y aceptas los términos ligados a este documento.',
        ]);

        $this->flujo->registrarLecturaTerminos($contract, auth()->user(), $terms, (int) $data['segundos'], (int) $data['paginas']);

        // Lo que sigue: sus datos (contrato) o revisar el documento.
        return redirect()->route('client.contracts.show', [$contract, 'paso' => $contract->isContract() && $this->faltantes($contract) ? 'datos' : 'revisar']);
    }

    public function sendCode(Contract $contract): JsonResponse
    {
        $this->autorizar($contract);
        abort_unless($contract->isSignable(), 403);
        abort_unless(auth()->user()->role === 'admin', 403, 'Solo el administrador de la cuenta puede firmar.');

        try {
            $this->flujo->enviarCodigo($contract, auth()->user());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['message' => 'Te enviamos un código de 6 dígitos a '.auth()->user()->email.'. Vence en '.config('cometax.firma.otp_minutos').' minutos.']);
    }

    public function sign(Request $request, Contract $contract): RedirectResponse
    {
        $this->autorizar($contract);
        abort_unless($contract->isSignable(), 403);
        $user = auth()->user();

        if ($user->role !== 'admin') {
            return back()->withErrors(['firma' => 'Solo el administrador de la cuenta puede firmar.']);
        }
        if ($this->faltanTerminos($contract)) {
            return redirect()->route('client.contracts.show', [$contract, 'paso' => 'terminos'])->withErrors(['terminos' => 'Antes de firmar, lee los términos y condiciones hasta el final.']);
        }
        if ($contract->isContract() && $this->faltantes($contract)) {
            return redirect()->route('client.contracts.show', [$contract, 'paso' => 'datos'])->withErrors(['datos' => 'Completa tus datos antes de firmar.']);
        }
        if (! $this->documentoLeido($contract)) {
            return redirect()->route('client.contracts.show', [$contract, 'paso' => 'revisar'])->withErrors(['documento' => 'Antes de firmar, lee el documento hasta la última hoja.']);
        }

        $conTestigo = $contract->isContract() && $request->input('metodo') === 'trazo' && $request->boolean('con_testigo');
        $data = $request->validate([
            'metodo' => ['required', Rule::in(['trazo', 'pdf'])],
            'firma_png' => ['required_if:metodo,trazo', 'nullable', 'string', 'max:900000'],
            'pdf_firmado' => ['required_if:metodo,pdf', 'nullable', 'file', 'mimes:pdf', 'max:20480'],
            'acepto_leer' => ['accepted'],
            'acepto_firma' => ['accepted'],
            'codigo' => ['required', 'digits:6'],
            // Testigo opcional (solo contratos y firma trazada en el portal).
            'con_testigo' => ['nullable', 'boolean'],
            'testigo_nombre' => [Rule::requiredIf($conTestigo), 'nullable', 'string', 'min:5', 'max:150', 'regex:/^[\pL\s.\'-]+$/u',
                function ($attr, $valor, $fail) use ($contract) {
                    if ($valor && mb_strtolower(trim($valor)) === mb_strtolower(trim((string) $contract->dato('cli_firmante')))) {
                        $fail('El testigo tiene que ser otra persona, no quien firma.');
                    }
                }],
            'testigo_png' => [Rule::requiredIf($conTestigo), 'nullable', 'string', 'max:900000'],
        ], [
            'testigo_nombre.required' => 'Escribe el nombre completo del testigo.',
            'testigo_nombre.regex' => 'El nombre del testigo solo lleva letras.',
            'testigo_nombre.min' => 'Escribe el nombre completo del testigo.',
            'testigo_png.required' => 'Falta la firma del testigo.',
            'firma_png.required_if' => 'Dibuja tu firma en el recuadro.',
            'pdf_firmado.required_if' => 'Sube el PDF firmado.',
            'acepto_leer.accepted' => 'Confirma que leíste el documento y los términos.',
            'acepto_firma.accepted' => 'Confirma que aceptas firmar electrónicamente.',
            'codigo.required' => 'Escribe el código que te llegó al correo.',
            'codigo.digits' => 'El código tiene 6 dígitos.',
        ]);

        $firma = $data['metodo'] === 'trazo'
            ? ['metodo' => 'trazo', 'png' => $this->pngDeFirma($data['firma_png'])]
            : ['metodo' => 'pdf', 'archivo' => $request->file('pdf_firmado')];
        $testigo = null;
        if ($conTestigo) {
            $testigo = ['nombre' => preg_replace('/\s+/', ' ', trim($data['testigo_nombre'])), 'png' => $this->pngDeFirma($data['testigo_png'], 'testigo_png')];
            $firma['testigo'] = $testigo;
        }

        $this->flujo->firmar(
            // La INE no se sube al portal: llega por correo y CometaX confirma que la recibió al aceptar.
            $contract, $user, $data['codigo'], $firma, [],
            $this->consentimiento($contract, $user, $data['metodo'], $testigo['nombre'] ?? null), $request,
        );

        return redirect()->route('client.contracts.show', $contract)
            ->with('status', 'Firmaste el documento. Te enviamos por correo el PDF firmado. '.($contract->isContract() ? 'Si aún no lo haces, mándanos copia de tu INE con el folio: en cuanto la recibamos lo aceptamos y te llega el ejemplar final.' : 'CometaX lo revisa y te manda el ejemplar final.'));
    }

    public function download(Contract $contract, string $tipo): Response
    {
        $this->autorizar($contract);
        $path = match ($tipo) {
            'enviado' => $contract->source_path,
            'firmado' => $contract->signed_path,
            'final' => $contract->final_path,
            'subido' => $contract->uploaded_pdf_path,
            default => null,
        };
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, "{$contract->folio}-{$tipo}.pdf");
    }

    /** PDF de ejemplo de cómo mandar la INE (credenciales ficticias, con el folio de este contrato). */
    public function ineExample(Contract $contract, EjemploIne $ejemplo): Response
    {
        $this->autorizar($contract);
        abort_unless($contract->isContract(), 404);

        return response($ejemplo->pdf($contract), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$contract->folio.'-ejemplo-como-enviar-ine.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Catálogo anexo (Anexo A) tal como se congeló al enviar este documento. */
    public function annex(Contract $contract, string $clave): Response
    {
        $this->autorizar($contract);
        $anexo = collect((array) $contract->dato('_anexos', []))->firstWhere('clave', $clave);
        abort_unless($anexo && Storage::disk('local')->exists($anexo['path']), 404);

        return response(Storage::disk('local')->get($anexo['path']), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$contract->folio.'-anexo-'.$anexo['letra'].'-'.$clave.'.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }

    // ------------------------------------------------------------------ apoyo

    private function autorizar(Contract $c): void
    {
        abort_unless($c->client_id === auth()->user()->client_id && $c->status !== 'borrador', 403);
    }

    /** Lectura completa posterior a la última captura de datos (si cambian los datos, se vuelve a leer). */
    private function documentoLeido(Contract $c): bool
    {
        $ultimaCaptura = $c->events()->where('event', 'datos_capturados')->max('id') ?? 0;

        return $c->events()->where('event', 'documento_leido')->where('id', '>', $ultimaCaptura)->exists();
    }

    private function faltanTerminos(Contract $c): bool
    {
        return ($c->termsVersion ?? TermsVersion::current()) !== null && ! $this->terminosLeidos($c);
    }

    private function terminosLeidos(Contract $c): bool
    {
        return $c->events()->where('event', 'terminos_leidos')->exists();
    }

    /** @return array<int, string> */
    private function faltantes(Contract $c): array
    {
        $req = ['cli_tipo', 'cli_nombre', 'cli_rfc', 'cli_domicilio', 'cli_firmante', 'cli_cargo', 'cli_id', 'cli_correo', 'contrata', 'factura', 'portafolio', 'priv_nombre', 'priv_correo', 'sensibles'];

        return array_values(array_filter($req, fn ($k) => blank($c->dato($k))));
    }

    private function pngDeFirma(string $dataUrl, string $campo = 'firma_png'): string
    {
        $bin = preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m) ? base64_decode($m[1], true) : false;
        if ($bin === false || ! str_starts_with($bin, "\x89PNG") || strlen($bin) > 650000) {
            throw ValidationException::withMessages([$campo => 'La firma no se pudo leer. Bórrala y vuelve a dibujarla.']);
        }

        $img = @imagecreatefromstring($bin);
        if (! $img || imagesx($img) < 200) {
            throw ValidationException::withMessages([$campo => 'La firma no se pudo leer. Bórrala y vuelve a dibujarla.']);
        }

        // Una firma de verdad pinta una buena cantidad de puntos; un clic suelto no.
        $w = imagesx($img);
        $h = imagesy($img);
        $tinta = 0;
        for ($x = 0; $x < $w; $x += 3) {
            for ($y = 0; $y < $h; $y += 3) {
                if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) < 64) {
                    $tinta++;
                }
            }
        }
        if ($tinta < 60) {
            imagedestroy($img);
            throw ValidationException::withMessages([$campo => 'La firma está casi vacía. Dibújala completa.']);
        }

        // Se recorta el espacio vacío alrededor para que la firma llene su recuadro en el PDF.
        imagesavealpha($img, true);
        $recorte = imagecropauto($img, IMG_CROP_TRANSPARENT);
        if ($recorte !== false && imagesx($recorte) > 20 && imagesy($recorte) > 10) {
            $pad = 12;
            $lienzo = imagecreatetruecolor(imagesx($recorte) + 2 * $pad, imagesy($recorte) + 2 * $pad);
            imagesavealpha($lienzo, true);
            imagealphablending($lienzo, false);
            imagefill($lienzo, 0, 0, imagecolorallocatealpha($lienzo, 0, 0, 0, 127));
            imagecopy($lienzo, $recorte, $pad, $pad, 0, 0, imagesx($recorte), imagesy($recorte));
            ob_start();
            imagepng($lienzo);
            $bin = ob_get_clean();
            imagedestroy($lienzo);
            imagedestroy($recorte);
        }
        imagedestroy($img);

        return $bin;
    }

    private function consentimiento(Contract $c, $user, string $metodo, ?string $testigo = null): string
    {
        $t = $c->termsVersion ?? TermsVersion::current();
        $quien = $c->dato('cli_firmante') ?: $user->name;
        $por = $c->dato('cli_nombre') ?: $c->client->name;

        return "Yo, {$quien}, por mi propio derecho o en representación de {$por}, declaro que leí completo en el portal «{$c->title}» "
            ."(folio {$c->folio}, huella SHA-256 {$c->source_sha256})"
            .($t ? " y los Términos y condiciones versión {$t->version} (huella SHA-256 {$t->sha256}), que leí completos en el portal antes de firmar" : '')
            .', que los datos que capturé son verdaderos y que tengo facultades para obligarme. '
            .'Acepto firmar por medios electrónicos y reconozco que esta firma tiene la misma validez que mi firma autógrafa, '
            .'conforme a los artículos 89, 89 bis, 90, 90 bis y 93 del Código de Comercio y 1803 y 1834 bis del Código Civil Federal. '
            .($metodo === 'trazo' ? 'Reconozco como mía la firma que tracé en el portal. ' : 'Reconozco como mío el PDF firmado que subí al portal. ')
            ."Confirmé mi identidad con un código de un solo uso enviado a {$user->email}."
            .($testigo ? " Firma como testigo {$testigo}, presente en el acto, quien trazó su firma en el mismo portal." : '');
    }

    private function nombres(): array
    {
        return [
            'cli_tipo' => 'tipo de persona', 'cli_nombre' => 'razón social o nombre', 'cli_rfc' => 'RFC',
            'cli_domicilio' => 'domicilio', 'cli_firmante' => 'quién firma', 'cli_cargo' => 'cargo',
            'cli_id_tipo' => 'tipo de identificación', 'cli_id_numero' => 'clave de elector o número de pasaporte', 'cli_correo' => 'correo para notificaciones',
            'contrata' => 'qué contratas', 'plan' => 'plan', 'modalidad' => 'modalidad', 'pago' => 'forma de pago de la mensualidad',
            'plan_inicio' => 'fecha de inicio', 'plan_dia_pago' => 'día de pago', 'extra_servicio' => 'servicio extra',
            'factura' => '¿necesitas factura?', 'fac_regimen' => 'régimen fiscal', 'fac_cp' => 'C.P. fiscal',
            'fac_uso' => 'uso de CFDI', 'fac_correo' => 'correo para facturas', 'portafolio' => 'permiso de portafolio',
            'priv_nombre' => 'responsable de datos personales', 'priv_correo' => 'correo del responsable de datos',
            'sensibles' => 'si tus sistemas tratan datos sensibles',
            'd1_nombre' => 'nombre del contacto autorizado', 'd1_correo' => 'correo del contacto autorizado', 'd1_autoriza' => 'qué autoriza el contacto',
            'i1_proyecto' => 'nombre del primer proyecto', 'i1_objetivo' => 'qué debe lograr el primer proyecto',
        ];
    }
}
