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
          <li>Que la identificación sea de quien firma ({{ $contract->signer_name }}) y esté vigente.</li>
          @if ($contract->signature_method === 'pdf')<li><b class="text-amber-200">Subió un PDF:</b> ábrelo y compáralo hoja por hoja contra el original enviado (mismas hojas, misma redacción, firma y rúbricas).</li>@endif
        </ul>
        <div class="mt-4 flex flex-wrap gap-3">
          <form method="POST" action="{{ route('admin.contracts.accept', $contract) }}" class="flex flex-wrap items-center gap-3">@csrf
            <label class="flex items-center gap-2 text-sm text-zinc-300"><input type="checkbox" name="confirmo" value="1" class="accent-violet-500"> Revisé datos, firma e identificación</label>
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
