@extends('layouts.admin')

@section('title', 'Nuevo documento')

@section('admin-content')

  <a href="{{ route('admin.contracts.index') }}" class="font-mono text-[11px] uppercase tracking-widest text-zinc-500 hover:text-white">← Contratos</a>
  <h1 class="mt-3 text-2xl font-semibold tracking-tight">Nuevo: {{ \App\Models\Contract::KINDS[$kind] }}</h1>
  <div class="mt-3 flex gap-2 text-xs">
    @foreach (\App\Models\Contract::KINDS as $k => $t)
      <a href="{{ route('admin.contracts.create', ['tipo' => $k, 'client' => $clientId]) }}" class="rounded-full border px-3 py-1.5 {{ $kind === $k ? 'border-white bg-white text-black' : 'border-white/15 text-zinc-400 hover:text-white' }}">{{ $t }}</a>
    @endforeach
  </div>

  @if ($kind === 'contrato' && ! $template)
    <div class="mt-6 rounded-card border border-amber-400/40 bg-amber-500/10 p-5 text-sm text-amber-100">Primero <a class="underline" href="{{ route('admin.contracts.index') }}">sube la plantilla</a> del contrato firmada por los dos prestadores.</div>
  @endif

  @if ($prefill ?? [])
    <p class="mt-4 rounded-xl border border-violet-400/40 bg-violet-500/10 px-4 py-3 text-sm text-violet-100">En su solicitud de cuenta pidió el plan <b>{{ config('cometax.planes.'.$prefill['plan'].'.nombre') }}</b> · {{ $prefill['modalidad'] === 'congelado' ? 'precio congelado 6 meses' : 'mes a mes' }}. Ya quedó marcado abajo; cámbialo si acordaron otra cosa.</p>
  @endif
  @include('admin.contracts.partials.form', ['kind' => $kind, 'clientId' => $clientId, 'requestId' => null, 'prefill' => $prefill ?? []])

@endsection
