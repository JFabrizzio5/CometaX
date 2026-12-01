@extends('layouts.client')

@section('title', 'Reportes')

@section('client-content')

  <a href="{{ route('client.projects') }}" class="font-mono text-[11px] uppercase tracking-widest text-zinc-500 hover:text-white">← Mis proyectos</a>
  <h1 class="mt-4 text-3xl font-semibold tracking-tight">Reportes de soluciones</h1>
  <p class="mt-2 max-w-2xl text-sm text-zinc-400">Cada periodo te enviamos qué problemas resolvimos, qué entregamos y qué sigue. Aquí quedan todos.</p>

  <div class="mt-8 grid gap-4 sm:grid-cols-2">
    @forelse ($reports as $r)
      <a href="{{ route('client.reports.download', $r) }}" target="_blank" class="card transition hover:border-violet-400/40">
        <p class="kicker">{{ $r->period_from->format('d/m/Y') }} – {{ $r->period_to->format('d/m/Y') }}{{ $r->project ? ' · '.$r->project->name : '' }}</p>
        <div class="mt-4 grid grid-cols-3 gap-2 text-center">
          <div><p class="text-2xl font-semibold text-violet-200">{{ $r->summary['resueltos'] }}</p><p class="text-xs text-zinc-500">resueltos</p></div>
          <div><p class="text-2xl font-semibold text-violet-200">{{ $r->summary['entregas'] }}</p><p class="text-xs text-zinc-500">entregas</p></div>
          <div><p class="text-2xl font-semibold text-violet-200">{{ $r->summary['abiertas'] }}</p><p class="text-xs text-zinc-500">en curso</p></div>
        </div>
        @if ($r->message)<p class="mt-4 text-sm text-zinc-300">{{ \Illuminate\Support\Str::limit($r->message, 160) }}</p>@endif
        <p class="mt-4 font-mono text-[11px] uppercase tracking-widest text-zinc-500">Abrir PDF →</p>
      </a>
    @empty
      <div class="sm:col-span-2 card text-center text-sm text-zinc-400">Todavía no hay reportes. Te llegan por correo y aparecen aquí.</div>
    @endforelse
  </div>

@endsection
