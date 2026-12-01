@extends('layouts.admin')

@section('title', 'Petición #'.$r->id)

@section('admin-content')

  <a href="{{ route('admin.project-requests.index') }}" class="font-mono text-[11px] uppercase tracking-widest text-zinc-500 hover:text-white">← Peticiones</a>
  <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
    <div>
      <p class="kicker">#{{ $r->id }} · {{ $r->kindLabel() }} · prioridad {{ $r->priority }}</p>
      <h1 class="mt-1 text-2xl font-semibold tracking-tight">{{ $r->title }}</h1>
      <p class="mt-1 text-sm text-zinc-400"><a class="underline" href="{{ route('admin.clients.show', $r->client) }}">{{ $r->client->name }}</a> · {{ $r->user?->name }} · {{ $r->created_at->format('d/m/Y H:i') }}</p>
    </div>
    @include('partials.estado', ['estado' => $r->status, 'texto' => $r->statusLabel()])
  </div>

  <div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="card lg:col-span-2 space-y-4 text-sm">
      <div><p class="kicker">Objetivo</p><p class="mt-1 whitespace-pre-line text-zinc-200">{{ $r->objective }}</p></div>
      @if ($r->description)<div><p class="kicker">Detalles</p><p class="mt-1 whitespace-pre-line text-zinc-300">{{ $r->description }}</p></div>@endif
      @if ($r->deliverables)<div><p class="kicker">Lo que espera recibir</p><p class="mt-1 whitespace-pre-line text-zinc-300">{{ $r->deliverables }}</p></div>@endif
      <div class="flex flex-wrap gap-6 text-zinc-400">
        @if ($r->project)<span>Sistema: <b class="text-zinc-200">{{ $r->project->name }}</b></span>@endif
        @if ($r->wanted_by)<span>Para: <b class="text-zinc-200">{{ $r->wanted_by->format('d/m/Y') }}</b></span>@endif
        @if ($r->budget)<span>Presupuesto: <b class="text-zinc-200">{{ $r->budget }}</b></span>@endif
      </div>
    </section>
    <form method="POST" action="{{ route('admin.project-requests.update', $r) }}" class="card space-y-3">
      @csrf @method('PUT')
      <label class="lbl">Estado</label>
      <select name="status" class="inp">@foreach (\App\Models\ProjectRequest::STATUS as $k => $t)<option value="{{ $k }}" @selected($r->status === $k)>{{ $t }}</option>@endforeach</select>
      <label class="lbl">Respuesta visible para el cliente</label>
      <textarea name="response" rows="4" class="inp">{{ $r->response }}</textarea>
      <button class="btn w-full">Guardar</button>
      <a href="{{ route('admin.messages.show', $r->client) }}" class="block text-center text-xs text-violet-300 underline">Escribirle un mensaje</a>
    </form>
  </div>

  @if ($r->contract)
    <section class="mt-6 card">
      <p class="kicker">Documento para firmar</p>
      <a href="{{ route('admin.contracts.show', $r->contract) }}" class="mt-2 inline-flex items-center gap-3 text-sm"><span class="font-mono">{{ $r->contract->folio }}</span> {{ $r->contract->kindLabel() }} @include('partials.estado', ['estado' => $r->contract->status, 'texto' => $r->contract->statusLabel()])</a>
    </section>
  @else
    <section class="mt-8">
      <h2 class="text-lg font-semibold">Responder con una ficha u orden de servicio</h2>
      <p class="mt-1 text-sm text-zinc-400">Se prellenan los datos de la petición. Ajusta alcance, lo que queda fuera, fechas y (si es extra) precio.
        @if ($contratoVigente) Contrato del cliente: <b>{{ $contratoVigente->folio }}</b>. @else <span class="text-amber-200">El cliente no tiene contrato vigente.</span> @endif</p>
      @php
        $tipo = request('tipo', $r->kind === 'servicio_extra' ? 'orden_servicio' : 'ficha_proyecto');
      @endphp
      <div class="mt-3 flex gap-2 text-xs">
        @foreach (['ficha_proyecto' => 'Ficha de proyecto (en cupo)', 'orden_servicio' => 'Orden de servicio (extra)'] as $k => $t)
          <a href="{{ route('admin.project-requests.show', [$r, 'tipo' => $k]) }}" class="rounded-full border px-3 py-1.5 {{ $tipo === $k ? 'border-white bg-white text-black' : 'border-white/15 text-zinc-400 hover:text-white' }}">{{ $t }}</a>
        @endforeach
      </div>
      @include('admin.contracts.partials.form', [
          'kind' => $tipo, 'clientId' => $r->client_id, 'requestId' => $r->id, 'projectId' => $r->project_id,
          'title' => ($tipo === 'orden_servicio' ? 'Orden de servicio · ' : 'Ficha de proyecto · ').$r->title,
          'prefill' => ['proyecto' => $r->title, 'objetivo' => $r->objective, 'entregables' => $r->deliverables, 'contrato_folio' => $contratoVigente?->folio, 'fecha_entrega' => $r->wanted_by?->format('d/m/Y')],
      ])
    </section>
  @endif

@endsection
