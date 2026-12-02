<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectRequest;
use App\Services\Correos;
use App\Services\Firma\Bitacora;
use App\Services\Firma\Contratacion;
use App\Services\Firma\SelloCometax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\Tcpdf\Fpdi;
use Symfony\Component\HttpFoundation\Response;

class ContratoAdminController extends Controller
{
    /** Campos comerciales que, si CometaX los llena, el cliente ya no puede cambiar. */
    private const PACTADOS = ['moneda', 'contrata', 'plan', 'modalidad', 'pago', 'plan_inicio', 'plan_dia_pago', 'extra_servicio', 'plan_mensualidad', 'plan_hasta'];

    public function __construct(private Contratacion $flujo) {}

    public function index(Request $request, SelloCometax $sello): View
    {
        $q = Contract::with('client', 'events')->latest();
        if ($s = $request->query('estado')) {
            $q->where('status', $s);
        }

        return view('admin.contracts.index', [
            'contracts' => $q->paginate(30)->withQueryString(),
            'template' => ContractTemplate::current(),
            'porAceptar' => Contract::where('status', 'firmado')->count(),
            'sello' => $sello->disponible() ? $sello->huella() : null,
            'latido' => Storage::disk('local')->exists('programador/latido.txt') ? Storage::disk('local')->lastModified('programador/latido.txt') : null,
            'catalogos' => collect(config('cometax.anexos_catalogo'))->map(fn ($a) => Storage::disk('local')->exists($a['ruta']) ? Storage::disk('local')->lastModified($a['ruta']) : null),
            'inePrestadores' => collect(config('cometax.ine_prestadores'))->map(fn ($r) => Storage::disk('local')->exists($r) ? Storage::disk('local')->lastModified($r) : null),
        ]);
    }

    public function uploadTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'version' => ['required', 'string', 'max:20'],
            'layout' => ['nullable', Rule::in(['contrato-v1.0'])],
            'file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        $bin = $request->file('file')->get();
        try {
            $paginas = (new Fpdi)->setSourceFile(StreamReader::createByString($bin));
        } catch (\Throwable $e) {
            return back()->withErrors(['file' => 'No se pudo leer el PDF para sellarlo (probablemente viene comprimido en formato PDF 1.5+). Expórtalo como PDF 1.4 o con «Imprimir → Guardar como PDF».']);
        }

        if ($data['layout'] && $paginas !== (require resource_path("plantillas/{$data['layout']}.php"))['paginas']) {
            return back()->withErrors(['layout' => "La plantilla tiene {$paginas} hojas y el mapa {$data['layout']} espera otra cantidad. Sube el contrato correcto o elige «sin mapa»."]);
        }

        $sha = hash('sha256', $bin);
        $path = "plantillas/contrato-{$data['version']}-".substr($sha, 0, 12).'.pdf';
        Storage::disk('local')->put($path, $bin);

        ContractTemplate::query()->update(['active' => false]);
        ContractTemplate::create([...$data, 'file_path' => $path, 'sha256' => $sha, 'pages' => $paginas, 'active' => true, 'uploaded_by' => auth('consultant')->id()]);

        return back()->with('status', "Plantilla {$data['version']} cargada ({$paginas} hojas). Los contratos nuevos la usan; los ya enviados conservan la suya.");
    }

    /** Frente de la INE de un prestador (imagen). Se guarda fuera del web y fuera de git. */
    public function uploadProviderId(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'prestador' => ['required', Rule::in(array_keys(config('cometax.ine_prestadores')))],
            'imagen' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:8192'],
        ], ['imagen.required' => 'Elige la imagen del frente de la INE.']);

        $bin = $request->file('imagen')->get();
        if (! @getimagesizefromstring($bin)) {
            return back()->withErrors(['imagen' => 'No se pudo leer la imagen.']);
        }
        Storage::disk('local')->put(config('cometax.ine_prestadores')[$data['prestador']], $bin);

        return back()->with('status', 'Listo: el frente de la INE de '.config('cometax.prestadores')[$data['prestador']].' se adjuntará al aceptar cada contrato.');
    }

    /** Catálogo vigente del Anexo A (PDF). Los contratos ya enviados conservan su copia. */
    public function uploadCatalog(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'anexo' => ['required', Rule::in(array_keys(config('cometax.anexos_catalogo')))],
            'archivo' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ], ['archivo.required' => 'Elige el PDF del catálogo.']);

        $bin = $request->file('archivo')->get();
        try {
            (new Fpdi)->setSourceFile(StreamReader::createByString($bin));
        } catch (\Throwable) {
            return back()->withErrors(['archivo' => 'No se pudo leer el PDF para anexarlo. Expórtalo de nuevo como PDF.']);
        }
        $anexo = config('cometax.anexos_catalogo')[$data['anexo']];
        Storage::disk('local')->put($anexo['ruta'], $bin);

        return back()->with('status', "{$anexo['nombre']} actualizado. Los documentos que envíes desde ahora lo llevan como Anexo {$anexo['letra']}.");
    }

    public function providerIdPreview(string $prestador): Response
    {
        $ruta = config("cometax.ine_prestadores.{$prestador}");
        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->response($ruta);
    }

    public function create(Request $request): View
    {
        return view('admin.contracts.create', [
            'clients' => Client::orderBy('name')->get(),
            'projects' => Project::orderBy('name')->get(['id', 'name', 'client_id']),
            'kind' => in_array($request->query('tipo'), array_keys(Contract::KINDS), true) ? $request->query('tipo') : 'contrato',
            'clientId' => $request->query('client'),
            'prefill' => $this->planDeSuSolicitud($request->query('client')),
            'template' => ContractTemplate::current(),
            'defaults' => config('cometax.contrato_defaults'),
            'planes' => config('cometax.planes'),
        ]);
    }

    /** Si el cliente pidió un plan al solicitar su cuenta, el contrato arranca con ese plan. */
    private function planDeSuSolicitud($clientId): array
    {
        $lead = $clientId ? Lead::where('client_id', $clientId)->where('source', 'solicitud_cuenta')->latest()->first() : null;
        $elegido = $lead?->planElegido();

        return $elegido ? ['contrata' => 'plan', ...$elegido] : [];
    }

    public function store(Request $request): RedirectResponse
    {
        $kind = $request->input('kind');
        $base = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'kind' => ['required', Rule::in(array_keys(Contract::KINDS))],
            'title' => ['nullable', 'string', 'max:200'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'project_request_id' => ['nullable', 'exists:project_requests,id'],
            'enviar' => ['nullable', 'boolean'],
            'data._mensaje' => ['nullable', 'string', 'max:1000'],
        ]);

        $reglas = $kind === 'contrato' ? [
            'data.ciudad_firma' => ['nullable', 'string', 'max:100'],
            'data.p1_rfc' => ['nullable', 'string', 'max:13'], 'data.p1_regimen' => ['nullable', 'string', 'max:100'], 'data.p1_id' => ['nullable', 'string', 'max:100'],
            'data.p2_rfc' => ['nullable', 'string', 'max:13'], 'data.p2_regimen' => ['nullable', 'string', 'max:100'], 'data.p2_id' => ['nullable', 'string', 'max:100'],
            'data.p_domicilio' => ['nullable', 'string', 'max:300'],
            'data.contrata' => ['nullable', Rule::in(['plan', 'extra', 'ambos'])],
            'data.plan' => ['nullable', Rule::in(array_keys(config('cometax.planes')))],
            'data.modalidad' => ['nullable', Rule::in(['congelado', 'mesames'])],
            'data.pago' => ['nullable', Rule::in(['prepago', '30'])],
            'data.plan_inicio' => ['nullable', 'date'],
            'data.plan_dia_pago' => ['nullable', 'integer', 'between:1,28'],
            'data.moneda' => ['nullable', Rule::in(['MXN', 'USD'])],
            // En dólares no hay precio de catálogo: la mensualidad se pacta aquí.
            'data.plan_mensualidad' => [Rule::requiredIf(fn () => $request->input('data.moneda') === 'USD' && $request->input('data.contrata') !== 'extra'), 'nullable', 'numeric', 'min:0'],
            'data.plan_hasta' => ['nullable', 'date'],
            'data.plan_diagnostico' => ['nullable', 'string', 'max:60'],
            'data.extra_servicio' => ['nullable', 'string', 'max:200'],
            'data.extra_precio' => ['nullable', 'numeric', 'min:0'],
            'data.cobra' => ['required', Rule::in(['joseph', 'jose', 'ambos'])],
            'data.reparto' => ['nullable', 'string', 'max:60'],
            'data.metodo' => ['required', Rule::in(['transferencia', 'efectivo', 'otro'])],
            // Si aún no hay cuenta fija, se deja vacía: el contrato dice que se notifica por correo de
            // contact@ tras la firma (botón «Enviar datos de pago» del expediente).
            'data.pago_clabe' => ['nullable', 'digits:18'],
            'data.pago_banco' => ['nullable', 'string', 'max:150'],
            'data.pago_otro' => ['required_if:data.metodo,otro', 'nullable', 'string', 'max:150'],
            'data.anexo_f' => ['required', Rule::in(['si', 'no'])],
            'data.condiciones_particulares' => ['nullable', 'string', 'max:1500'],
        ] : [
            'data.proyecto' => ['required', 'string', 'max:200'],
            'data.contrato_folio' => ['nullable', 'string', 'max:40'],
            'data.objetivo' => ['required', 'string', 'max:2000'],
            'data.entregables' => ['required', 'string', 'max:3000'],
            'data.fuera_alcance' => ['required', 'string', 'max:2000'],
            'data.tamano' => ['nullable', Rule::in(['chico', 'mediano', 'grande', 'no aplica'])],
            'data.etapas' => ['nullable', 'string', 'max:2000'],
            'data.fecha_inicio' => ['nullable', 'string', 'max:40'],
            'data.fecha_entrega' => ['nullable', 'string', 'max:40'],
            'data.criterios' => ['required', 'string', 'max:2000'],
            'data.precio' => [$kind === 'orden_servicio' ? 'required' : 'nullable', 'string', 'max:100'],
            'data.anticipo' => ['nullable', 'string', 'max:100'],
            'data.notas' => ['nullable', 'string', 'max:1500'],
        ];
        $data = array_filter($request->validate($reglas)['data'] ?? [], fn ($v) => $v !== null && $v !== '');
        if (filled($base['data']['_mensaje'] ?? null)) {
            $data['_mensaje'] = $base['data']['_mensaje'];
        }
        if ($kind === 'contrato') {
            $data['_bloqueados'] = array_values(array_intersect(self::PACTADOS, array_keys($data)));
        }

        $contract = $this->flujo->crear(Client::findOrFail($base['client_id']), $kind, $data, auth('consultant')->user(), [
            'title' => $base['title'] ?? null,
            'project_id' => $base['project_id'] ?? null,
            'project_request_id' => $request->input('project_request_id'),
        ]);

        if ($peticion = ProjectRequest::find($request->input('project_request_id'))) {
            $peticion->update(['contract_id' => $contract->id, 'status' => $request->boolean('enviar') ? 'cotizada' : 'en_revision']);
        }

        if ($request->boolean('enviar')) {
            $this->flujo->enviar($contract, auth('consultant')->user());

            return redirect()->route('admin.contracts.show', $contract)->with('status', "Enviado al cliente ({$contract->folio}). Le llegó un correo con las instrucciones.");
        }

        return redirect()->route('admin.contracts.show', $contract)->with('status', "Borrador {$contract->folio} creado. Revísalo y envíalo cuando esté listo.");
    }

    public function show(Contract $contract, Bitacora $bitacora): View
    {
        return view('admin.contracts.show', [
            'inePrestadoresCargadas' => collect(config('cometax.ine_prestadores'))->every(fn ($r) => Storage::disk('local')->exists($r)),
            'contract' => $contract->load('client', 'events', 'template', 'termsVersion', 'signer', 'acceptedBy', 'projectRequest'),
            'cadena' => $bitacora->verificar($contract),
        ]);
    }

    public function send(Contract $contract): RedirectResponse
    {
        $this->flujo->enviar($contract, auth('consultant')->user());

        return back()->with('status', 'Enviado. Al cliente le llegó el correo con las instrucciones para firmar.');
    }

    public function accept(Request $request, Contract $contract): RedirectResponse
    {
        // Si la INE ya se marcó como recibida con su botón, no se vuelve a pedir la casilla.
        $pideIne = $contract->isContract() && ! $contract->events()->where('event', 'ine_del_cliente_recibida_por_correo')->exists();
        $inePrestadoresCargadas = collect(config('cometax.ine_prestadores'))->every(fn ($r) => Storage::disk('local')->exists($r));
        $request->validate([
            'confirmo' => ['accepted'],
            'ine_recibida' => [$pideIne ? 'accepted' : 'nullable'],
            'ine_enviada' => [$contract->isContract() && ! $inePrestadoresCargadas ? 'accepted' : 'nullable'],
        ], [
            'confirmo.accepted' => 'Confirma que revisaste datos y firma.',
            'ine_recibida.accepted' => 'Antes de aceptar, confirma que recibiste por correo la INE del cliente con la leyenda del folio.',
            'ine_enviada.accepted' => 'Antes de aceptar, envíale por correo copia de las INE de Joseph y José Ángel y confírmalo.',
        ]);
        $pago = $request->validate([
            'clabe' => ['nullable', 'digits:18', 'required_with:banco'],
            'banco' => ['nullable', 'string', 'max:150', 'required_with:clabe'],
        ], ['clabe.digits' => 'La CLABE tiene 18 dígitos.']);
        $this->flujo->aceptar($contract, auth('consultant')->user(), $request, [
            'ine_recibida' => $request->boolean('ine_recibida'),
            'ine_enviada' => $request->boolean('ine_enviada'),
        ]);

        if (! empty($pago['clabe'])) {
            $this->registrarDatosDePago($contract->fresh(), $pago['clabe'], $pago['banco'], app(Correos::class), app(Bitacora::class));
        }

        return back()->with('status', 'Aceptado. Se generó el ejemplar final y se envió al cliente con copia al buzón.'.(! empty($pago['clabe']) ? ' Los datos de pago salieron en un correo aparte.' : ''));
    }

    public function reject(Request $request, Contract $contract): RedirectResponse
    {
        $data = $request->validate(['motivo' => ['required', 'string', 'max:1000']]);
        $this->flujo->rechazar($contract, auth('consultant')->user(), $data['motivo']);

        return back()->with('status', 'Le pedimos la corrección al cliente por correo.');
    }

    /** Paso propio: CometaX recibió por correo la INE del cliente (sin aceptar todavía). */
    public function markIdReceived(Contract $contract, Bitacora $bitacora): RedirectResponse
    {
        abort_unless($contract->isContract() && $contract->status === 'firmado', 403, 'Solo aplica a un contrato firmado en revisión.');
        if (! $contract->events()->where('event', 'ine_del_cliente_recibida_por_correo')->exists()) {
            $bitacora->registrar($contract, 'ine_del_cliente_recibida_por_correo', auth('consultant')->user(), [
                'buzon' => config('cometax.buzon'), 'identificacion' => $contract->dato('cli_id'),
            ]);
        }

        return redirect()->to(route('admin.contracts.show', $contract).'#aceptar')
            ->with('status', 'Listo: quedó registrado que recibiste su INE. El último paso es aceptar el contrato.');
    }

    /** Datos de pago por correo formal (con copia a los dos prestadores) y registro en la bitácora. */
    public function sendPaymentDetails(Request $request, Contract $contract, Correos $correos, Bitacora $bitacora): RedirectResponse
    {
        $data = $request->validate([
            'clabe' => ['required', 'digits:18'],
            'banco' => ['required', 'string', 'max:150'],
        ], ['clabe.digits' => 'La CLABE tiene 18 dígitos.']);
        abort_unless($contract->signed_at, 403, 'Los datos de pago se envían después de la firma.');

        $this->registrarDatosDePago($contract, $data['clabe'], $data['banco'], $correos, $bitacora);

        return back()->with('status', 'Datos de pago enviados al cliente por correo, con copia a los dos prestadores.');
    }

    private function registrarDatosDePago(Contract $c, string $clabe, string $banco, Correos $correos, Bitacora $bitacora): void
    {
        $ok = $correos->datosDePago($c, $clabe, $banco);
        $c->data = array_merge($c->data ?? [], ['_pago_notificado' => ['clabe' => $clabe, 'banco' => $banco, 'fecha' => now()->toIso8601String(), 'correo' => $ok]]);
        $c->save();
        $bitacora->registrar($c, 'datos_de_pago_notificados', auth('consultant')->user(), [
            'clabe_termina_en' => substr($clabe, -4), 'clabe_sha256' => hash('sha256', $clabe), 'banco' => $banco, 'correo' => $ok,
        ]);
    }

    /** Recordatorio manual al cliente (lo que falta para firmar, su INE o el vencimiento). */
    public function remind(Request $request, Contract $contract, Correos $correos, Bitacora $bitacora): RedirectResponse
    {
        $data = $request->validate(['tipo' => ['required', Rule::in(['firma', 'ine', 'vencimiento'])]]);
        abort_if($data['tipo'] === 'vencimiento' && ! $contract->vigencia(), 422, 'Este contrato no tiene fechas de plan.');

        $ok = $correos->recordatorio($contract, $data['tipo']);
        $bitacora->registrar($contract, 'recordatorio_enviado', auth('consultant')->user(), ['tipo' => $data['tipo'], 'automatico' => false, 'correo' => $ok]);

        return $ok ? back()->with('status', 'Recordatorio enviado al cliente.')
            : back()->withErrors(['correo' => 'No salió el correo; revisa la configuración de correo.']);
    }

    public function cancel(Request $request, Contract $contract): RedirectResponse
    {
        abort_if($contract->status === 'vigente', 403, 'Un documento vigente no se cancela aquí: se termina conforme al contrato.');
        $this->flujo->cancelar($contract, auth('consultant')->user(), $request->input('motivo'));

        return back()->with('status', 'Documento cancelado.');
    }

    public function download(Contract $contract, string $tipo, ?int $i = null): Response
    {
        $path = match ($tipo) {
            'enviado' => $contract->source_path,
            'firmado' => $contract->signed_path,
            'final' => $contract->final_path,
            'subido' => $contract->uploaded_pdf_path,
            'firma' => $contract->signature_path,
            'identificacion' => $contract->identity_files[$i ?? 0]['path'] ?? null,
            default => null,
        };
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $contract->folio.'-'.basename($path));
    }
}
