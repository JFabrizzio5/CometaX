@extends('layouts.client')

@section('title', 'Inicio')

@php
    $statusLabels = ['activo' => 'En curso', 'en_revision' => 'En revisión', 'finalizado' => 'Terminado'];
    $porFirmar = $client->contracts()->whereIn('status', ['enviado', 'rechazado'])->latest()->get();
    $enRevision = $client->contracts()->where('status', 'firmado')->count();
    $vigente = $client->contracts()->where('kind', 'contrato')->where('status', 'vigente')->latest()->first();
    $sinLeer = $client->messages()->where('sender', 'cometax')->whereNull('read_at')->count();
    $peticiones = $client->projectRequests()->whereIn('status', ['enviada', 'en_revision', 'cotizada'])->count();

    $pasos = [];
    foreach ($porFirmar as $c) {
        $pasos[] = ['tono' => 'violet', 'titulo' => ($c->status === 'rechazado' ? 'Corrige y vuelve a firmar: ' : 'Firma: ').$c->title,
            'texto' => $c->status === 'rechazado' ? 'Te dejamos una nota con lo que hay que corregir.' : 'Llena tus datos, revisa y firma con el mouse o el trackpad.',
            'url' => route('client.contracts.show', $c), 'cta' => 'Firmar'];
    }
    if ($sinLeer) {
        $pasos[] = ['tono' => 'sky', 'titulo' => "Tienes {$sinLeer} mensaje(s) de CometaX", 'texto' => 'Léelos y responde desde la bandeja.', 'url' => route('client.messages'), 'cta' => 'Leer'];
    }
    if ($enRevision) {
        $pasos[] = ['tono' => 'zinc', 'titulo' => 'Estamos revisando lo que firmaste', 'texto' => 'Si es tu contrato y aún no nos mandas tu INE por correo, hazlo para que podamos aceptarlo. Después te llega el ejemplar final.', 'url' => route('client.contracts'), 'cta' => 'Ver'];
    }
    if (! $vigente && ! $porFirmar->count() && ! $enRevision) {
        $pasos[] = ['tono' => 'zinc', 'titulo' => 'Tu contrato está en preparación', 'texto' => 'Te avisamos por correo en cuanto esté listo para firmar.', 'url' => route('client.help'), 'cta' => 'Cómo funciona'];
    }
@endphp

@section('client-content')

  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <p class="kicker">{{ $client->name }}</p>
      <h1 class="mt-2 text-3xl font-semibold tracking-tight">Hola, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}</h1>
      <p class="mt-1 text-sm text-zinc-400">
        @if ($vigente)
          Contrato vigente <span class="text-white">{{ $vigente->folio }}</span>
          @if ($vigente->dato('plan')) · Plan <span class="text-white">{{ config('cometax.planes.'.$vigente->dato('plan').'.nombre') }}</span>@endif
        @else
          Aquí ves tus proyectos, firmas tus documentos y hablas con el equipo.
        @endif
      </p>
    </div>
  </div>

  {{-- Lo que sigue --}}
  @if ($pasos)
    <section class="mt-8 space-y-3">
      <h2 class="kicker">Lo que sigue</h2>
      @foreach ($pasos as $p)
        @php $tono = ['violet' => 'border-violet-400/40 bg-violet-500/10', 'sky' => 'border-sky-400/30 bg-sky-500/10', 'zinc' => 'border-white/10 bg-white/[0.03]'][$p['tono']]; @endphp
        <a href="{{ $p['url'] }}" class="flex flex-wrap items-center justify-between gap-4 rounded-card border {{ $tono }} px-6 py-5 transition hover:border-white/30">
          <div>
            <p class="font-medium">{{ $p['titulo'] }}</p>
            <p class="mt-1 text-sm text-zinc-400">{{ $p['texto'] }}</p>
          </div>
          <span class="btn-pri h-10">{{ $p['cta'] }} →</span>
        </a>
      @endforeach
    </section>
  @endif

  {{-- Acciones rápidas --}}
  <section class="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    @foreach ([
        [route('client.incidents'), 'Algo no funciona', 'Repórtalo con una captura; te decimos qué sigue.'],
        [route('client.requests.create'), 'Quiero algo nuevo', 'Pide un proyecto, módulo o cambio de forma formal.'],
        [route('client.calendar'), 'Agendar reunión', 'L–V de 12:00 a 19:00, hora de CDMX.'],
        [route('client.messages'), 'Escribirle al equipo', 'Mensaje en el portal; también nos llega por correo.'],
    ] as [$url, $t, $d])
      <a href="{{ $url }}" class="card transition hover:border-violet-400/40 hover:bg-violet-500/[0.06]">
        <p class="font-medium">{{ $t }}</p>
        <p class="mt-1.5 text-sm text-zinc-400">{{ $d }}</p>
      </a>
    @endforeach
  </section>

  <div class="mt-8 grid gap-4 sm:grid-cols-3">
    <a href="{{ route('client.projects') }}" class="card transition hover:border-white/25">
      <p class="kicker">Proyectos en curso</p>
      <p class="mt-3 text-3xl font-semibold tracking-tight">{{ $stats['proyectos_activos'] }}</p>
    </a>
    <a href="{{ route('client.incidents') }}" class="card transition hover:border-white/25">
      <p class="kicker">Problemas abiertos</p>
      <p class="mt-3 text-3xl font-semibold tracking-tight {{ $stats['incidencias_abiertas'] > 0 ? 'text-amber-300' : '' }}">{{ $stats['incidencias_abiertas'] }}</p>
    </a>
    <a href="{{ route('client.requests.index') }}" class="card transition hover:border-white/25">
      <p class="kicker">Peticiones abiertas</p>
      <p class="mt-3 text-3xl font-semibold tracking-tight">{{ $peticiones }}</p>
    </a>
  </div>

  <div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="card">
      <div class="flex items-center justify-between">
        <h2 class="kicker">Tus proyectos</h2>
        <a href="{{ route('client.projects') }}" class="font-mono text-[10px] uppercase tracking-widest text-zinc-500 hover:text-white transition">Ver todos →</a>
      </div>
      <ul class="mt-4 divide-y divide-white/5">
        @forelse ($client->projects->take(4) as $p)
          <li class="py-4">
            <div class="flex items-center justify-between gap-3">
              <a href="{{ route('client.projects.show', $p) }}" class="text-sm font-medium hover:underline underline-offset-4">{{ $p->name }}</a>
              <span class="text-xs text-zinc-400">{{ $statusLabels[$p->status] ?? $p->status }}</span>
            </div>
            <div class="mt-2 h-1.5 w-full rounded-full bg-white/10 overflow-hidden"><div class="h-full rounded-full bg-violet-400" style="width: {{ (int) $p->progress_percent }}%"></div></div>
            <p class="mt-1 text-xs text-zinc-500">{{ $p->progress_percent }}% de avance</p>
          </li>
        @empty
          <li class="py-8 text-center text-sm text-zinc-500">Aún no hay proyectos. <a class="text-violet-300 underline" href="{{ route('client.requests.create') }}">Pide uno</a>.</li>
        @endforelse
      </ul>
    </section>

    <section class="card">
      <h2 class="kicker">Avisos y actividad</h2>
      <ul class="mt-4 divide-y divide-white/5">
        @foreach ($avisos as $a)
          <li class="py-3">
            <p class="text-sm font-medium">{{ $a->title }}</p>
            <p class="mt-1 text-sm text-zinc-400">{{ $a->body }}</p>
            <p class="mt-1 text-xs text-zinc-600">{{ $a->published_at?->format('d/m/Y') }}</p>
          </li>
        @endforeach
        @foreach ($actividad as $act)
          <li class="py-3">
            <p class="text-sm text-zinc-200">{{ $act->description ?? $act->action }}</p>
            <p class="mt-1 text-xs text-zinc-500">{{ $act->project?->name }} · {{ $act->occurred_at?->format('d/m H:i') }}</p>
          </li>
        @endforeach
        @if ($avisos->isEmpty() && $actividad->isEmpty())
          <li class="py-6 text-center text-sm text-zinc-500">Sin novedades por ahora.</li>
        @endif
      </ul>
    </section>
  </div>

  @if ($proximasCitas->isNotEmpty())
    <section class="mt-6 card">
      <div class="flex items-center justify-between">
        <h2 class="kicker">Próximas reuniones</h2>
        <a href="{{ route('client.calendar') }}" class="font-mono text-[10px] uppercase tracking-widest text-zinc-500 hover:text-white transition">Calendario →</a>
      </div>
      <ul class="mt-4 divide-y divide-white/5">
        @foreach ($proximasCitas as $c)
          <li class="py-3 flex items-center justify-between gap-3">
            <div>
              <p class="text-sm">{{ ucfirst(str_replace('_', ' ', $c->meeting_type)) }}</p>
              <p class="text-xs text-zinc-500">{{ $c->appointment_date->format('d/m') }} · {{ substr($c->start_time, 0, 5) }}</p>
            </div>
            <span class="text-xs {{ $c->status === 'confirmada' ? 'text-emerald-300' : 'text-sky-300' }}">{{ $c->status }}</span>
          </li>
        @endforeach
      </ul>
    </section>
  @endif

@endsection
