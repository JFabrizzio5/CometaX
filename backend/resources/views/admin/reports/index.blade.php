@extends('layouts.admin')

@section('title', 'Reporte de soluciones · '.$client->name)

@php
    $q = ['desde' => $f['desde']->toDateString(), 'hasta' => $f['hasta']->toDateString(), 'secciones' => $f['secciones'], 'project_id' => $f['project']?->id];
    $r = $datos['resumen'];
    $sinSolucion = $datos['avisos']['sin_solucion'];
@endphp

@section('admin-content')

  <a href="{{ route('admin.clients.show', $client) }}" class="font-mono text-[11px] uppercase tracking-widest text-zinc-500 hover:text-white">← {{ $client->name }}</a>
  <h1 class="mt-3 text-2xl font-semibold tracking-tight">Reporte de soluciones</h1>
  <p class="mt-1 max-w-3xl text-sm text-zinc-400">Lo que se resolvió, se entregó y sigue en curso en un periodo. <b class="text-zinc-200">No lleva horas.</b> Sale de las incidencias resueltas (con su «Qué hicimos»), los hitos terminados, las fichas firmadas y los avances.</p>

  <form method="GET" action="{{ route('admin.reports.index', $client) }}" class="mt-6 card grid gap-4 lg:grid-cols-4">
    <div><label class="lbl">Desde</label><input type="date" name="desde" value="{{ $q['desde'] }}" class="inp"></div>
    <div><label class="lbl">Hasta</label><input type="date" name="hasta" value="{{ $q['hasta'] }}" class="inp"></div>
    <div class="lg:col-span-2"><label class="lbl">Proyecto</label>
      <select name="project_id" class="inp"><option value="">Todos los proyectos del cliente</option>@foreach ($client->projects as $p)<option value="{{ $p->id }}" @selected($f['project']?->id === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
    <div class="lg:col-span-4">
      <span class="lbl">Secciones</span>
      <div class="mt-2 grid gap-2 sm:grid-cols-3">
        @foreach ($secciones as $k => $t)
          <label class="opt"><input type="checkbox" name="secciones[]" value="{{ $k }}" class="accent-violet-500" @checked(in_array($k, $f['secciones'], true))> {{ $t }}</label>
        @endforeach
      </div>
    </div>
    <div class="lg:col-span-4 flex justify-end"><button class="btn">Actualizar vista previa</button></div>
  </form>

  <div class="mt-6 grid gap-4 sm:grid-cols-4">
    @foreach ([[$r['resueltos'], 'problemas resueltos'], [$r['entregas'], 'entregas terminadas'], [$r['dias_promedio'] ?? '—', 'días promedio en resolver'], [$r['abiertas'], 'pendientes en curso']] as [$n, $t])
      <div class="card"><p class="text-3xl font-semibold text-violet-200">{{ $n }}</p><p class="mt-1 text-sm text-zinc-400">{{ $t }}</p></div>
    @endforeach
  </div>

  @if ($sinSolucion->isNotEmpty())
    <div class="mt-6 rounded-card border border-amber-400/40 bg-amber-500/10 p-5 text-sm text-amber-100">
      <p class="font-medium">{{ $sinSolucion->count() }} problema(s) resuelto(s) no dicen qué se hizo. En el reporte saldrían solo como «Resuelto».</p>
      <p class="mt-1 text-amber-200/80">Llena «Qué hicimos (solución)» para que el cliente vea el valor del trabajo:</p>
      <ul class="mt-2 flex flex-wrap gap-2">
        @foreach ($sinSolucion as $i)
          <li><a target="_blank" href="{{ route('admin.incidents.edit', $i) }}" class="chip border-amber-400/40 text-amber-100 hover:bg-amber-500/20">{{ $i->ticket_code }} · {{ \Illuminate\Support\Str::limit($i->title, 40) }}</a></li>
        @endforeach
      </ul>
    </div>
  @endif

  <div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="lg:col-span-2 overflow-hidden rounded-card border border-white/10 bg-white">
      <iframe src="{{ route('admin.reports.preview', $client) }}?{{ http_build_query($q) }}#view=FitH" class="h-[75vh] w-full" title="Vista previa"></iframe>
    </section>

    <form method="POST" action="{{ route('admin.reports.send', $client) }}" class="card space-y-4 self-start">
      @csrf
      @foreach (['desde', 'hasta', 'project_id'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $q[$k] }}">@endforeach
      @foreach ($f['secciones'] as $s)<input type="hidden" name="secciones[]" value="{{ $s }}">@endforeach
      <p class="text-lg font-semibold">Enviar al cliente</p>
      <div>
        <p class="lbl">Le llega a</p>
        <ul class="mt-2 space-y-1 text-sm">
          @forelse ($destinatarios as $d)<li class="text-zinc-200">{{ $d }}</li>@empty<li class="text-red-300">Sin correo: agrega un usuario al cliente.</li>@endforelse
        </ul>
        <p class="hint">Copia oculta a {{ config('cometax.buzon') }}. Queda también en su portal.</p>
      </div>
      <div><label class="lbl">Mensaje (opcional, va arriba del reporte)</label><textarea name="mensaje" rows="4" class="inp" placeholder="Ej. Este mes cerramos la migración y estabilizamos la facturación.">{{ old('mensaje') }}</textarea></div>
      <label class="flex items-start gap-2 text-sm text-zinc-300"><input type="checkbox" name="confirmo" value="1" class="mt-1 accent-violet-500"> Revisé la vista previa y los destinatarios. Enviar un correo no se deshace.</label>
      <button class="btn-violet w-full" @disabled($destinatarios->isEmpty())>Enviar reporte</button>
    </form>
  </div>

  <section class="mt-8 card">
    <p class="kicker">Enviados</p>
    <ul class="mt-3 divide-y divide-white/5 text-sm">
      @forelse ($enviados as $e)
        <li class="flex flex-wrap items-center justify-between gap-3 py-3">
          <div>
            <p>{{ $e->period_from->format('d/m/Y') }} – {{ $e->period_to->format('d/m/Y') }}{{ $e->project ? ' · '.$e->project->name : '' }}</p>
            <p class="text-xs text-zinc-500">{{ $e->sent_at ? 'Enviado '.$e->sent_at->format('d/m/Y H:i') : 'Guardado sin correo' }} · {{ $e->sender?->name }} · {{ $e->summary['resueltos'] }} resueltos · {{ $e->summary['entregas'] }} entregas</p>
          </div>
          <a target="_blank" href="{{ route('admin.reports.download', [$client, $e]) }}" class="btn h-9">PDF</a>
        </li>
      @empty
        <li class="py-6 text-center text-zinc-500">Aún no se le ha enviado ningún reporte.</li>
      @endforelse
    </ul>
  </section>

@endsection
