@extends('layouts.admin')

@section('title', $contract->folio)

@php
    $tz = 'America/Mexico_City';
    $f = fn ($d) => $d?->timezone($tz)->format('d/m/Y H:i:s') ?? '—';
    $datos = collect($contract->data ?? [])->reject(fn ($v, $k) => str_starts_with($k, '_') || blank($v) || ! is_scalar($v));
@endphp

@section('admin-content')

  <a href="{{ route('admin.contracts.index') }}" class="font-mono text-[11px] uppercase tracking-widest text-zinc-500 hover:text-white">← Contratos</a>
  <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
    <div>
      <p class="kicker">{{ $contract->kindLabel() }} · {{ $contract->folio }}</p>
      <h1 class="mt-1 text-2xl font-semibold tracking-tight">{{ $contract->title }}</h1>
      <p class="mt-1 text-sm text-zinc-400"><a class="underline" href="{{ route('admin.clients.show', $contract->client) }}">{{ $contract->client->name }}</a>
        @if ($contract->projectRequest) · de la <a class="underline" href="{{ route('admin.project-requests.show', $contract->projectRequest) }}">petición #{{ $contract->projectRequest->id }}</a>@endif</p>
    </div>
    @include('partials.estado', ['estado' => $contract->status, 'texto' => $contract->statusLabel()])
  </div>

  <div class="mt-6">@include('partials.expediente', ['contract' => $contract, 'admin' => true])</div>

  @if ($contract->dato('metodo') === 'transferencia' && $contract->signed_at && ! $contract->dato('pago_clabe'))
    @php $pn = $contract->dato('_pago_notificado'); @endphp
    <section class="mt-4 card">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p class="kicker">Datos de pago</p>
          @if ($pn)
            <p class="mt-1 text-sm text-emerald-200">Enviados el {{ \Illuminate\Support\Carbon::parse($pn['fecha'])->timezone('America/Mexico_City')->format('d/m/Y H:i') }} · CLABE terminación {{ substr($pn['clabe'], -4) }} · {{ $pn['banco'] }}</p>
          @else
            <p class="mt-1 text-sm text-amber-200">El contrato dice que la cuenta se notifica por correo. Aún no se la mandas.</p>
          @endif
        </div>
      </div>
      <form method="POST" action="{{ route('admin.contracts.payment', $contract) }}" class="mt-4 grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
        @csrf
        <input name="clabe" class="inp !mt-0" maxlength="18" inputmode="numeric" placeholder="CLABE (18 dígitos)" required>
        <input name="banco" class="inp !mt-0" placeholder="Banco y titular" required>
        <button class="btn-violet" onclick="return confirm('¿Enviar estos datos de pago al cliente? Le llega por correo con copia a los dos.')">{{ $pn ? 'Enviar nueva cuenta' : 'Enviar datos de pago' }}</button>
      </form>
      <p class="mt-2 text-xs text-zinc-500">Se envía desde el buzón oficial con aviso antifraude y queda en la bitácora. Si cambian de cuenta, manda la nueva desde aquí: el correo es la constancia.</p>
    </section>
  @endif
  @if (in_array($contract->status, ['firmado', 'vigente'], true))
    <p class="mt-3 text-xs text-zinc-500">Página pública del contrato completo (la misma del QR de la constancia): <a class="text-violet-300 underline break-all" target="_blank" href="{{ $contract->urlVerificacion() }}">{{ $contract->urlVerificacion() }}</a></p>
  @endif

  {{-- Acciones según el estado --}}
  <div class="mt-6 grid gap-4 lg:grid-cols-3">
    <section class="card lg:col-span-2">
      @if ($contract->status === 'borrador')
        <p class="font-medium">Borrador: el cliente todavía no lo ve.</p>
        <p class="mt-1 text-sm text-zinc-400">Al enviarlo se congela el PDF (con su huella) y le llega un correo con las instrucciones.</p>
        <form method="POST" action="{{ route('admin.contracts.send', $contract) }}" class="mt-4">@csrf<button class="btn-violet">Enviar al cliente</button></form>
      @elseif (in_array($contract->status, ['enviado', 'rechazado']))
        <p class="font-medium">Esperando firma del cliente.</p>
        <p class="mt-1 text-sm text-zinc-400">Enviado {{ $f($contract->sent_at) }} · {{ $contract->viewed_at ? 'lo abrió '.$f($contract->viewed_at) : 'aún no lo abre' }}.</p>
        <form method="POST" action="{{ route('admin.contracts.send', $contract) }}" class="mt-4 inline">@csrf<button class="btn">Reenviar correo</button></form>
      @elseif ($contract->status === 'firmado')
        <p class="font-medium text-sky-200">El cliente firmó. Revisa y acepta.</p>
        <ul class="mt-2 list-disc pl-5 text-sm text-zinc-400">
          <li>Que los datos de la carátula estén completos y correctos.</li>
          @if ($contract->isContract())
            <li>Que en {{ config('cometax.buzon') }} haya llegado la INE de {{ $contract->signer_name }} con el asunto «INE · {{ $contract->folio }}», vigente y con la leyenda del folio. Debe coincidir con la clave capturada: <b class="text-zinc-200">{{ $contract->dato('cli_id', '—') }}</b>.</li>
          @endif
          @if ($contract->signature_method === 'pdf')<li><b class="text-amber-200">Subió un PDF:</b> ábrelo y compáralo hoja por hoja contra el original enviado (mismas hojas, misma redacción, firma y rúbricas).</li>@endif
        </ul>
        <div class="mt-4 flex flex-wrap gap-3">
          <form id="aceptar" method="POST" action="{{ route('admin.contracts.accept', $contract) }}" class="w-full scroll-mt-24 space-y-2">@csrf
            <label class="flex items-start gap-2 text-sm text-zinc-300"><input type="checkbox" name="confirmo" value="1" class="mt-1 accent-violet-500"> Revisé los datos y la firma.</label>
            @if ($contract->isContract())
              @php
                $asunto = 'Identificaciones de los prestadores · '.$contract->folio;
                $cuerpo = "Hola {$contract->signer_name},\n\nTe compartimos copia de las INE de Joseph Fabrizzio Hernández González y José Ángel Soriano Aguilar para el contrato {$contract->folio} (Anexo H), con la leyenda «Copia exclusiva para el contrato CometaX núm. {$contract->folio}».\n\nSaludos,\nCometaX";
              @endphp
              @if ($contract->events->contains('event', 'ine_del_cliente_recibida_por_correo'))
                <p class="text-sm text-emerald-200">✓ INE del cliente recibida ({{ $contract->events->firstWhere('event', 'ine_del_cliente_recibida_por_correo')->actor_name }}).</p>
              @else
                <label class="flex items-start gap-2 text-sm text-zinc-300"><input type="checkbox" name="ine_recibida" value="1" class="mt-1 accent-violet-500"> Recibí por correo la INE del cliente con la leyenda del folio, coincide con su clave y el correo trae la frase «He leído el contrato…, acepto los Términos y condiciones… y envío mi identificación vigente…».</label>
              @endif
              @if ($inePrestadoresCargadas)
                <p class="rounded-xl border border-emerald-400/30 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-200">Al aceptar, el correo al cliente lleva solo el ejemplar final, los términos (Anexo G) y el frente de sus INE con la leyenda de este folio (Anexo H).</p>
              @else
                <label class="flex items-start gap-2 text-sm text-zinc-300"><input type="checkbox" name="ine_enviada" value="1" class="mt-1 accent-violet-500">
                  <span>Le envié copia de nuestras INE (Joseph y José Ángel) con la leyenda del folio.
                    <a class="text-violet-300 underline" href="mailto:{{ $contract->signer_email }}?cc={{ rawurlencode(config('cometax.buzon')) }}&subject={{ rawurlencode($asunto) }}&body={{ rawurlencode($cuerpo) }}">Abrir el correo ya escrito</a> (adjunta los archivos desde tu equipo).</span></label>
                <p class="text-xs text-zinc-500">Si subes el frente de sus INE en «Contratos y firmas», esto se hace solo.</p>
              @endif
              <p class="text-xs text-zinc-500">La INE del cliente no se guarda en el servidor: llega por correo y aquí solo queda el registro.</p>
            @endif
            @if ($contract->isContract() && $contract->dato('metodo') === 'transferencia' && ! $contract->dato('pago_clabe') && ! $contract->dato('_pago_notificado'))
              <details class="rounded-xl border border-white/10 p-3 text-sm">
                <summary class="cursor-pointer text-zinc-300">Opcional: mandarle ya los datos de pago (CLABE)</summary>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                  <input name="clabe" class="inp !mt-0" maxlength="18" inputmode="numeric" placeholder="CLABE (18 dígitos)">
                  <input name="banco" class="inp !mt-0" placeholder="Banco y titular">
                </div>
                <p class="mt-2 text-xs text-zinc-500">Sale en un correo aparte, justo después de la aceptación, con copia a los dos.</p>
              </details>
            @endif
            <button class="btn-violet">Aceptar en nombre de CometaX</button>
          </form>
        </div>
        <form method="POST" action="{{ route('admin.contracts.reject', $contract) }}" class="mt-4 flex flex-wrap gap-2">@csrf
          <input name="motivo" class="inp !mt-0 flex-1" placeholder="Qué debe corregir (le llega por correo)" required>
          <button class="btn">Pedir corrección</button>
        </form>
      @elseif ($contract->status === 'vigente')
        <p class="font-medium text-emerald-200">Vigente. Aceptado por {{ $contract->acceptedBy?->name }} el {{ $f($contract->accepted_at) }}.</p>
      @else
        <p class="font-medium text-zinc-400">Cancelado.</p>
      @endif
      @if (! in_array($contract->status, ['vigente', 'cancelado']))
        <form method="POST" action="{{ route('admin.contracts.cancel', $contract) }}" class="mt-5" onsubmit="return confirm('¿Cancelar este documento? Queda en la bitácora.')">@csrf
          <button class="text-xs text-red-300 underline">Cancelar documento</button>
        </form>
      @endif
    </section>

    <section class="card text-sm">
      <p class="kicker">Archivos</p>
      <div class="mt-3 flex flex-col gap-2">
        @foreach (['final' => 'Ejemplar final', 'firmado' => 'Firmado por el cliente', 'subido' => 'PDF que subió', 'enviado' => 'Original enviado', 'firma' => 'Imagen de la firma'] as $t => $label)
          @php $campo = ['final' => 'final_path', 'firmado' => 'signed_path', 'subido' => 'uploaded_pdf_path', 'enviado' => 'source_path', 'firma' => 'signature_path'][$t]; @endphp
          @if ($contract->$campo)<a target="_blank" href="{{ route('admin.contracts.download', [$contract, $t]) }}" class="btn h-9 justify-start">{{ $label }}</a>@endif
        @endforeach
        @foreach ($contract->identity_files ?? [] as $i => $id)
          <a target="_blank" href="{{ route('admin.contracts.download', [$contract, 'identificacion', $i]) }}" class="btn h-9 justify-start">Identificación {{ $i + 1 }}</a>
        @endforeach
      </div>
    </section>
  </div>

  <div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card">
      <p class="kicker">Evidencia de la firma</p>
      <dl class="mt-3 space-y-2 text-sm">
        @foreach ([
            'Firmante' => $contract->signer_name ? $contract->signer_name.' · '.$contract->signer_email : null,
            'Método' => $contract->signature_method === 'trazo' ? 'Firma trazada en el portal' : ($contract->signature_method === 'pdf' ? 'PDF firmado subido' : null),
            'Firmado' => $contract->signed_at ? $f($contract->signed_at) : null,
            'IP' => $contract->signer_ip,
            'Navegador' => $contract->signer_user_agent,
            'Código al correo' => $contract->otp_verified_at ? 'Confirmado '.$f($contract->otp_verified_at) : null,
            'Términos' => $contract->termsVersion ? 'v'.$contract->termsVersion->version : null,
        ] as $k => $v)
          @if ($v)<div class="grid grid-cols-3 gap-2"><dt class="text-zinc-500">{{ $k }}</dt><dd class="col-span-2 break-words text-zinc-200">{{ $v }}</dd></div>@endif
        @endforeach
      </dl>
      <div class="mt-4 space-y-1 font-mono text-[10px] text-zinc-500 break-all">
        @foreach (['Enviado' => $contract->source_sha256, 'Firmado' => $contract->signed_sha256, 'PDF subido' => $contract->uploaded_pdf_sha256, 'Final' => $contract->final_sha256, 'Firma (imagen)' => $contract->signature_sha256] as $k => $v)
          @if ($v)<p>{{ $k }}: {{ $v }}</p>@endif
        @endforeach
      </div>
    </section>

    <section class="card">
      <div class="flex items-center justify-between">
        <p class="kicker">Bitácora encadenada</p>
        <span class="chip {{ $cadena['ok'] ? 'border-emerald-400/40 text-emerald-200' : 'border-red-400/40 text-red-200' }}">{{ $cadena['ok'] ? 'Íntegra · '.$cadena['eventos'] : 'Alterada en #'.$cadena['roto_en'] }}</span>
      </div>
      <ol class="mt-4 max-h-96 space-y-3 overflow-y-auto text-sm">
        @foreach ($contract->events as $e)
          <li class="border-l border-white/10 pl-3">
            <p class="text-zinc-200">{{ str_replace('_', ' ', $e->event) }} <span class="text-xs text-zinc-500">· {{ $e->actor_name ?? $e->actor_type }}</span></p>
            <p class="text-xs text-zinc-500">{{ $f($e->created_at) }} · {{ $e->ip ?? '—' }}</p>
            @if ($e->details)<p class="mt-0.5 break-all font-mono text-[10px] text-zinc-600">{{ json_encode($e->details, JSON_UNESCAPED_UNICODE) }}</p>@endif
            <p class="font-mono text-[10px] text-zinc-600">{{ substr($e->hash, 0, 24) }}…</p>
          </li>
        @endforeach
      </ol>
    </section>
  </div>

  @if ($datos->isNotEmpty())
    <section class="mt-6 card">
      <p class="kicker">Datos de la carátula</p>
      <dl class="mt-3 grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-2">
        @foreach ($datos as $k => $v)
          <div class="grid grid-cols-5 gap-2"><dt class="col-span-2 font-mono text-[11px] text-zinc-500">{{ $k }}</dt><dd class="col-span-3 break-words text-zinc-200">{{ $v }}</dd></div>
        @endforeach
      </dl>
    </section>
  @endif

@endsection
