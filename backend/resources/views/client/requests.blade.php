@extends('layouts.client')

@section('title', 'Peticiones')

@section('client-content')

  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <p class="kicker">Pedir un proyecto</p>
      <h1 class="mt-2 text-3xl font-semibold tracking-tight">Tus peticiones</h1>
      <p class="mt-2 max-w-2xl text-sm text-zinc-400">Para un proyecto nuevo, un módulo o un cambio, haz una petición formal. Te respondemos con una <b class="text-zinc-200">ficha de proyecto</b> (si entra en el cupo de tu plan) o una <b class="text-zinc-200">orden de servicio</b> con precio (si es extra), y la firmas aquí mismo.</p>
    </div>
    <a href="{{ route('client.requests.create') }}" class="btn-violet">+ Nueva petición</a>
  </div>

  <ol class="mt-8 grid gap-3 sm:grid-cols-4 text-sm">
    @foreach (['Pides lo que necesitas', 'Lo revisamos y te mandamos la ficha', 'Firmas la ficha en el portal', 'Empezamos a trabajar'] as $i => $t)
      <li class="rounded-card border border-white/10 bg-white/[0.02] px-4 py-3"><span class="font-mono text-violet-300">{{ $i + 1 }}</span> <span class="text-zinc-300">{{ $t }}</span></li>
    @endforeach
  </ol>

  <div class="mt-8 space-y-3">
    @forelse ($requests as $r)
      <div class="card">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="kicker">#{{ $r->id }} · {{ $r->kindLabel() }}{{ $r->project ? ' · '.$r->project->name : '' }}</p>
            <p class="mt-2 font-medium">{{ $r->title }}</p>
            <p class="mt-1 text-sm text-zinc-400">{{ \Illuminate\Support\Str::limit($r->objective, 180) }}</p>
          </div>
          @include('partials.estado', ['estado' => $r->status, 'texto' => $r->statusLabel()])
        </div>
        @if ($r->response)
          <p class="mt-4 rounded-xl border border-white/10 bg-white/[0.02] p-3 text-sm text-zinc-300"><span class="text-zinc-500">CometaX:</span> {{ $r->response }}</p>
        @endif
        @if ($r->contract && $r->contract->status !== 'borrador')
          <a href="{{ route('client.contracts.show', $r->contract) }}" class="{{ $r->contract->isSignable() ? 'btn-violet' : 'btn' }} mt-4">
            {{ $r->contract->isSignable() ? 'Revisar y firmar la '.mb_strtolower($r->contract->kindLabel()) : 'Ver '.mb_strtolower($r->contract->kindLabel()).' ('.$r->contract->statusLabel().')' }} →
          </a>
        @endif
        <p class="mt-3 text-xs text-zinc-600">Enviada el {{ $r->created_at->format('d/m/Y H:i') }}</p>
      </div>
    @empty
      <div class="card text-center text-sm text-zinc-400">Aún no has hecho peticiones.</div>
    @endforelse
  </div>

@endsection
