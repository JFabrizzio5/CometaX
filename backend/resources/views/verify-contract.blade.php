@extends('layouts.app')

@section('title', 'Verificar contrato')

@php
    $tz = 'America/Mexico_City';
    $f = fn ($d) => $d?->copy()->timezone($tz)->format('d/m/Y H:i') ?? '—';
    $mask = fn (?string $s) => $s ? collect(explode(' ', $s))->map(fn ($w) => mb_strlen($w) <= 3 ? $w : mb_substr($w, 0, 2).str_repeat('•', min(6, mb_strlen($w) - 2)))->implode(' ') : '—';
@endphp

@section('content')
@component('partials.auth-shell', ['ancho' => 'max-w-2xl'])
  <p class="kicker">Verificación del contrato completo</p>

  @if (! $c)
    <h1 class="mt-2 text-2xl font-semibold tracking-tight text-red-200">✕ No se puede verificar este enlace</h1>
    <p class="mt-2 text-sm text-zinc-400">El enlace está incompleto o no corresponde a ningún documento emitido por CometaX. Escanea de nuevo el QR de la constancia, o comprueba el archivo en <a class="text-violet-300 underline" href="{{ route('verify.show') }}">la página de verificación</a>.</p>
  @else
    @php $p = $c->progreso(); @endphp
    <h1 class="mt-2 text-2xl font-semibold tracking-tight {{ $c->status === 'vigente' ? 'text-emerald-200' : 'text-white' }}">
      {{ $c->status === 'vigente' ? '✓ Contrato auténtico y vigente' : '✓ Documento auténtico · '.$c->statusLabel() }}
    </h1>
    <p class="mt-1 text-sm text-zinc-400">{{ $c->kindLabel() }} · folio <b class="text-white">{{ $c->folio }}</b> · emitido por CometaX</p>

    <dl class="mt-6 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
      <div><dt class="text-zinc-400">Cliente</dt><dd class="text-white">{{ $mask($c->dato('cli_nombre', $c->client->name)) }}</dd></div>
      <div><dt class="text-zinc-400">Firmó por el cliente</dt><dd class="text-white">{{ $mask($c->signer_name) }}</dd></div>
      <div><dt class="text-zinc-400">Enviado</dt><dd class="text-white">{{ $f($c->sent_at) }}</dd></div>
      <div><dt class="text-zinc-400">Firmado por el cliente</dt><dd class="text-white">{{ $f($c->signed_at) }}</dd></div>
      <div><dt class="text-zinc-400">Aceptado por CometaX</dt><dd class="text-white">{{ $f($c->accepted_at) }}</dd></div>
      <div><dt class="text-zinc-400">Avance</dt><dd class="text-white">{{ $p['hechos'] }} de {{ $p['total'] }} pasos</dd></div>
    </dl>

    <h2 class="mt-8 kicker">Qué incluye</h2>
    <ul class="mt-3 space-y-2 text-sm">
      <li class="rounded-xl border border-white/10 px-4 py-3"><b>{{ $c->kindLabel() }}</b> · {{ $c->source_pages }} hojas<br><span class="break-all font-mono text-[10px] text-zinc-500">SHA-256 del documento enviado {{ $c->source_sha256 }}</span></li>
      @foreach ((array) $c->dato('_anexos', []) as $a)
        <li class="rounded-xl border border-white/10 px-4 py-3"><b>Anexo {{ $a['letra'] }}</b> · {{ $a['nombre'] }}<br><span class="break-all font-mono text-[10px] text-zinc-500">SHA-256 {{ $a['sha256'] }}</span></li>
      @endforeach
      @if ($c->termsVersion)
        <li class="rounded-xl border border-white/10 px-4 py-3"><b>Anexo G</b> · Términos y condiciones v{{ $c->termsVersion->version }}<br><span class="break-all font-mono text-[10px] text-zinc-500">SHA-256 {{ $c->termsVersion->sha256 }}</span></li>
      @endif
      @if ($c->isContract())
        <li class="rounded-xl border border-white/10 px-4 py-3"><b>Anexo H</b> · Identificaciones de las partes (intercambiadas por correo, no publicadas)</li>
      @endif
    </ul>

    <h2 class="mt-8 kicker">Ejemplares registrados</h2>
    <ul class="mt-3 space-y-2 text-sm">
      @if ($c->final_sha256)
        <li class="rounded-xl border border-emerald-400/30 bg-emerald-500/5 px-4 py-3"><b>Ejemplar final</b> (firmado y aceptado){{ $c->dato('_codigos_final') ? ' · '.count($c->dato('_codigos_final')).' hojas' : '' }}<br><span class="break-all font-mono text-[10px] text-zinc-400">SHA-256 {{ $c->final_sha256 }}</span></li>
      @endif
      @if ($c->signed_sha256)
        <li class="rounded-xl border border-white/10 px-4 py-3"><b>Ejemplar firmado por el cliente</b>{{ $c->dato('_codigos_firmado') ? ' · '.count($c->dato('_codigos_firmado')).' hojas' : '' }}<br><span class="break-all font-mono text-[10px] text-zinc-500">SHA-256 {{ $c->signed_sha256 }}</span></li>
      @endif
    </ul>
    <p class="mt-2 text-xs text-zinc-500">Para comprobar que tu archivo es idéntico, súbelo en <a class="text-violet-300 underline" href="{{ route('verify.show') }}">la página de verificación</a>: su huella debe coincidir con una de estas.</p>

    <div class="mt-8 rounded-xl border px-4 py-3 text-sm {{ $cadena['ok'] ? 'border-emerald-400/30 text-emerald-200' : 'border-red-400/40 text-red-200' }}">
      {{ $cadena['ok'] ? 'Bitácora íntegra: '.$cadena['eventos'].' registros encadenados, ninguno alterado.' : 'La bitácora presenta alteraciones. Avisa a '.config('cometax.buzon').'.' }}
    </div>
    @if ($huellaSello)
      <p class="mt-4 text-xs text-zinc-500">Los PDF van sellados por CometaX (certificado con huella <span class="break-all font-mono">{{ $huellaSello }}</span>).</p>
    @endif
  @endif
@endcomponent
@endsection
