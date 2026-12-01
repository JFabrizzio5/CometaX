@extends('layouts.app')

@section('title', 'Verificar documento')

@php
    $mask = function (?string $s) {
        if (! $s) return '—';
        return collect(explode(' ', $s))->map(fn ($w) => mb_strlen($w) <= 3 ? $w : mb_substr($w, 0, 2).str_repeat('•', min(6, mb_strlen($w) - 2)))->implode(' ');
    };
@endphp

@section('content')
@component('partials.auth-shell', ['ancho' => 'max-w-2xl'])
  <p class="kicker">Verificación de documentos</p>
  <h1 class="mt-2 text-2xl font-semibold tracking-tight">¿Este documento es auténtico?</h1>
  <p class="mt-2 text-sm text-zinc-400">Comprueba un contrato, ficha u orden de servicio firmado en el portal de CometaX. No se guarda el archivo que subas.</p>

  @if ($resultado)
    <div class="mt-6 rounded-2xl border p-5 {{ $resultado['ok'] ? 'border-emerald-400/40 bg-emerald-500/10' : 'border-red-400/40 bg-red-500/10' }}">
      <p class="text-lg font-semibold {{ $resultado['ok'] ? 'text-emerald-200' : 'text-red-200' }}">{{ $resultado['ok'] ? '✓' : '✕' }} {{ $resultado['titulo'] }}</p>
      @if ($resultado['ok'])
        @php $c = $resultado['contract']; @endphp
        <dl class="mt-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
          <div><dt class="text-zinc-400">Folio</dt><dd class="text-white">{{ $c->folio }}</dd></div>
          <div><dt class="text-zinc-400">Documento</dt><dd class="text-white">{{ $c->kindLabel() }}</dd></div>
          <div><dt class="text-zinc-400">Cliente</dt><dd class="text-white">{{ $mask($c->dato('cli_nombre', $c->client->name)) }}</dd></div>
          <div><dt class="text-zinc-400">Estado</dt><dd class="text-white">{{ $c->statusLabel() }}</dd></div>
          <div><dt class="text-zinc-400">Firmado por el cliente</dt><dd class="text-white">{{ $c->signed_at?->timezone('America/Mexico_City')->format('d/m/Y H:i') ?? '—' }}</dd></div>
          <div><dt class="text-zinc-400">Aceptado por CometaX</dt><dd class="text-white">{{ $c->accepted_at?->timezone('America/Mexico_City')->format('d/m/Y H:i') ?? '—' }}</dd></div>
          @isset($resultado['tipo'])<div class="sm:col-span-2"><dt class="text-zinc-400">Qué archivo es</dt><dd class="text-white">{{ $resultado['tipo'] }}</dd></div>@endisset
          @isset($resultado['ejemplar'])<div class="sm:col-span-2"><dt class="text-zinc-400">Ejemplar</dt><dd class="text-white">{{ $resultado['ejemplar'] === 'final' ? 'Final (firmado y aceptado)' : 'Firmado por el cliente' }}</dd></div>@endisset
          <div class="sm:col-span-2"><dt class="text-zinc-400">Bitácora</dt><dd class="{{ $resultado['cadena']['ok'] ? 'text-emerald-200' : 'text-red-200' }}">{{ $resultado['cadena']['ok'] ? 'Íntegra: '.$resultado['cadena']['eventos'].' registros encadenados sin alteraciones' : 'Con alteraciones: avisar a CometaX' }}</dd></div>
        </dl>
        @isset($resultado['codigo'])@endisset
        @if (($resultado['modo'] ?? '') === 'codigo')
          <p class="mt-4 text-xs text-zinc-400">Revisa que el texto de esa hoja sea igual al de tu ejemplar. Para comprobar el archivo completo, súbelo abajo.</p>
        @endif
      @else
        <p class="mt-2 text-sm text-red-100/80">{{ $resultado['detalle'] }}</p>
      @endif
      @isset($resultado['sha'])<p class="mt-4 break-all font-mono text-[10px] text-zinc-400">SHA-256 del archivo: {{ $resultado['sha'] }}</p>@endisset
    </div>
  @endif

  <div class="mt-6 grid gap-4 sm:grid-cols-2">
    <form method="POST" action="{{ route('verify.check') }}" enctype="multipart/form-data" class="rounded-2xl border border-white/10 p-5">
      @csrf
      <p class="font-medium">Subir el PDF</p>
      <p class="mt-1 text-xs text-zinc-400">Compara la huella SHA-256 del archivo completo. Si cambió una sola letra o una hoja, no coincide.</p>
      <input type="file" name="archivo" accept="application/pdf" class="mt-4 block w-full text-xs text-zinc-300 file:mr-3 file:rounded-control file:border-0 file:bg-white file:px-3 file:py-2 file:text-xs file:font-semibold file:text-black" required>
      <button class="btn-pri mt-4 w-full">Verificar archivo</button>
    </form>
    <form method="GET" action="{{ route('verify.show') }}" class="rounded-2xl border border-white/10 p-5">
      <p class="font-medium">Código de una hoja</p>
      <p class="mt-1 text-xs text-zinc-400">Viene al pie de cada hoja (o escanea su QR). Sirve para revisar una copia impresa hoja por hoja.</p>
      <label class="lbl mt-4">Folio</label><input name="folio" value="{{ $folio }}" class="inp uppercase" placeholder="CTX-2026-0001" required>
      <label class="lbl mt-3">Código de hoja</label><input name="codigo" value="{{ $codigo }}" class="inp uppercase" placeholder="AB12C-D34EF" required>
      <button class="btn mt-4 w-full">Verificar hoja</button>
    </form>
  </div>

  <details class="mt-6 text-sm text-zinc-400">
    <summary class="cursor-pointer text-zinc-300">Otras formas de comprobarlo</summary>
    <ul class="mt-3 space-y-2">
      <li>• <b>Sello digital:</b> abre el PDF en Adobe Acrobat Reader → panel «Firmas». Si alguien lo editó después de sellarlo, dice que el documento fue modificado.@if ($huellaSello) Huella del certificado de CometaX: <span class="break-all font-mono text-[10px]">{{ $huellaSello }}</span>@endif</li>
      <li>• <b>Correo:</b> la huella del documento y de la bitácora se enviaron por correo al firmante y a {{ config('cometax.buzon') }} al momento de firmar.</li>
      <li>• <b>Rúbrica y numeración:</b> cada hoja lleva la rúbrica del cliente al margen y «hoja X de N»; una hoja intercalada rompe la numeración y no tiene código válido.</li>
    </ul>
  </details>
@endcomponent
@endsection
