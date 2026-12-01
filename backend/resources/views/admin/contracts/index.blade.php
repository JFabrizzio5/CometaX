@extends('layouts.admin')

@section('title', 'Contratos y firmas')

@section('admin-content')

  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <p class="kicker">Clientes y firmas</p>
      <h1 class="mt-1 text-2xl font-semibold tracking-tight">Contratos, fichas y órdenes</h1>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="{{ route('admin.contracts.create', ['tipo' => 'contrato']) }}" class="btn-pri">+ Contrato</a>
      <a href="{{ route('admin.contracts.create', ['tipo' => 'ficha_proyecto']) }}" class="btn">+ Ficha de proyecto</a>
      <a href="{{ route('admin.contracts.create', ['tipo' => 'orden_servicio']) }}" class="btn">+ Orden de servicio</a>
    </div>
  </div>

  @if ($porAceptar)
    <a href="{{ route('admin.contracts.index', ['estado' => 'firmado']) }}" class="mt-6 flex items-center justify-between rounded-card border border-sky-400/40 bg-sky-500/10 px-5 py-3 text-sm text-sky-100">
      <span><b>{{ $porAceptar }} documento(s) firmado(s) esperan tu aceptación.</b> Revisa datos, firma e identificación y acéptalos.</span><span>Revisar →</span>
    </a>
  @endif

  <div class="mt-6 grid gap-4 lg:grid-cols-2">
    <section class="card">
      <p class="kicker">Plantilla del contrato</p>
      @if ($template)
        <p class="mt-2 text-sm">{{ $template->name }} · v{{ $template->version }} · {{ $template->pages }} hojas · {{ $template->layout ? 'datos sobre los campos' : 'datos en hoja anexa' }}</p>
        <p class="mt-1 break-all font-mono text-[10px] text-zinc-500">SHA-256 {{ $template->sha256 }}</p>
      @else
        <p class="mt-2 text-sm text-amber-200">Falta subir el contrato firmado por los dos prestadores. Sin plantilla no se pueden crear contratos.</p>
      @endif
      <details class="mt-4" @if (! $template) open @endif>
        <summary class="cursor-pointer text-sm text-violet-300">Subir {{ $template ? 'otra versión' : 'plantilla' }}</summary>
        <form method="POST" action="{{ route('admin.contracts.template') }}" enctype="multipart/form-data" class="mt-4 grid gap-3 sm:grid-cols-2">
          @csrf
          <div><label class="lbl">Nombre</label><input name="name" value="Contrato de prestación de servicios tecnológicos" class="inp" required></div>
          <div><label class="lbl">Versión</label><input name="version" value="1.0" class="inp" required></div>
          <div class="sm:col-span-2"><label class="lbl">Mapa de campos</label>
            <select name="layout" class="inp"><option value="contrato-v1.0">Contrato llenable v1.0 (11 hojas): escribe los datos sobre cada campo</option><option value="">Sin mapa: los datos van en una hoja anexa</option></select></div>
          <div class="sm:col-span-2"><label class="lbl">PDF firmado por Joseph y José Ángel</label><input type="file" name="file" accept="application/pdf" class="mt-2 block w-full text-sm text-zinc-300 file:mr-3 file:rounded-control file:border-0 file:bg-white file:px-4 file:py-2 file:text-sm file:font-semibold file:text-black" required></div>
          <button class="btn-pri sm:col-span-2">Cargar plantilla</button>
        </form>
      </details>
    </section>
    <section class="card text-sm">
      <p class="kicker">Sello digital de CometaX</p>
      @if ($sello)
        <p class="mt-2 text-emerald-200">Activo. Cada PDF firmado sale sellado.</p>
        <p class="mt-1 break-all font-mono text-[10px] text-zinc-500">{{ $sello }}</p>
      @else
        <p class="mt-2 text-amber-200">Sin certificado: los PDF salen sin sello. En el servidor corre <code class="font-mono">php artisan cometax:certificado</code>.</p>
      @endif
      <p class="mt-3 text-zinc-400">Además del sello, cada documento lleva rúbrica por hoja, códigos de hoja, QR, huellas SHA-256 por correo y bitácora encadenada. Verificación pública en <a class="text-violet-300 underline" href="{{ route('verify.show') }}" target="_blank">/verificar</a>.</p>
    </section>
  </div>

  @php $vivo = $latido && $latido > now()->subMinutes(5)->timestamp; @endphp
  <section class="mt-4 rounded-card border p-5 text-sm {{ $vivo ? 'border-emerald-400/30 bg-emerald-500/5' : 'border-amber-400/40 bg-amber-500/10' }}">
    @if ($vivo)
      <p class="text-emerald-200"><b>Recordatorios automáticos activos.</b> El programador corrió por última vez {{ \Illuminate\Support\Carbon::createFromTimestamp($latido)->diffForHumans() }}. Salen todos los días a las 10:00.</p>
    @else
      <p class="text-amber-100"><b>Los recordatorios automáticos no están corriendo.</b> {{ $latido ? 'El programador se detuvo '.\Illuminate\Support\Carbon::createFromTimestamp($latido)->diffForHumans().'.' : 'El programador nunca ha corrido en este servidor.' }}
        Falta el cron en hPanel → Avanzado → Trabajos Cron, cada minuto:</p>
      <code class="mt-2 block break-all rounded-lg bg-black/40 px-3 py-2 font-mono text-xs text-zinc-200">cd /home/u413918370/domains/cometax.click/laravel && /usr/bin/php artisan schedule:run >> /dev/null 2>&1</code>
    @endif
  </section>

  <section class="mt-4 card">
    <p class="kicker">Anexo A · Catálogos vigentes</p>
    <p class="mt-1 text-sm text-zinc-400">Van dentro del contrato (y el de servicios extra también en las órdenes de servicio) y adjuntos al correo de envío. Cada documento guarda la copia vigente al enviarse.</p>
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
      @foreach (config('cometax.anexos_catalogo') as $clave => $a)
        <form method="POST" action="{{ route('admin.contracts.catalog') }}" enctype="multipart/form-data" class="rounded-xl border border-white/10 p-4 space-y-2">
          @csrf
          <input type="hidden" name="anexo" value="{{ $clave }}">
          <p class="text-sm font-medium">{{ $a['nombre'] }}</p>
          @if ($catalogos[$clave])
            <p class="text-xs text-emerald-300">Cargado el {{ \Illuminate\Support\Carbon::createFromTimestamp($catalogos[$clave])->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</p>
          @else
            <p class="text-xs text-amber-200">Falta: los documentos saldrán sin este anexo.</p>
          @endif
          <input type="file" name="archivo" accept="application/pdf" class="block w-full text-xs text-zinc-300 file:mr-3 file:rounded-control file:border-0 file:bg-white file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-black" required>
          <button class="btn h-9">{{ $catalogos[$clave] ? 'Reemplazar' : 'Subir' }} catálogo</button>
        </form>
      @endforeach
    </div>
  </section>

  <section class="mt-4 card">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <p class="kicker">Anexo H · INE de los prestadores (solo el frente)</p>
        <p class="mt-1 text-sm text-zinc-400">Al aceptar un contrato se le mandan al cliente, solas, con la leyenda «Copia exclusiva para el contrato CometaX núm. … — fecha …». Se guardan fuera de la web y fuera de git.</p>
      </div>
    </div>
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
      @foreach (config('cometax.prestadores') as $clave => $nombre)
        <form method="POST" action="{{ route('admin.contracts.provider-id') }}" enctype="multipart/form-data" class="rounded-xl border border-white/10 p-4 space-y-2">
          @csrf
          <input type="hidden" name="prestador" value="{{ $clave }}">
          <p class="text-sm font-medium">{{ $nombre }}</p>
          @if ($inePrestadores[$clave])
            <p class="text-xs text-emerald-300">Cargada el {{ \Illuminate\Support\Carbon::createFromTimestamp($inePrestadores[$clave])->timezone('America/Mexico_City')->format('d/m/Y H:i') }} · <a class="underline" target="_blank" href="{{ route('admin.contracts.provider-id.show', $clave) }}">ver</a></p>
          @else
            <p class="text-xs text-amber-200">Falta. Sin ella, al aceptar tendrás que mandarla tú por correo.</p>
          @endif
          <input type="file" name="imagen" accept="image/jpeg,image/png" class="block w-full text-xs text-zinc-300 file:mr-3 file:rounded-control file:border-0 file:bg-white file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-black" required>
          <button class="btn h-9">{{ $inePrestadores[$clave] ? 'Reemplazar' : 'Subir' }} frente</button>
        </form>
      @endforeach
    </div>
  </section>

  <div class="mt-6 flex flex-wrap gap-2 text-xs">
    @foreach (['' => 'Todos'] + \App\Models\Contract::STATUS as $k => $t)
      <a href="{{ route('admin.contracts.index', $k ? ['estado' => $k] : []) }}" class="rounded-full border px-3 py-1.5 {{ request('estado', '') === $k ? 'border-white bg-white text-black' : 'border-white/15 text-zinc-400 hover:text-white' }}">{{ $t }}</a>
    @endforeach
  </div>

  <div class="mt-4 overflow-x-auto rounded-card border border-white/10">
    <table class="w-full text-sm">
      <thead class="bg-white/[0.03] text-left font-mono text-[10px] uppercase tracking-widest text-zinc-500"><tr><th class="px-4 py-3">Folio</th><th class="px-4 py-3">Cliente</th><th class="px-4 py-3">Documento</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3">Avance / vigencia</th><th class="px-4 py-3">Actualizado</th></tr></thead>
      <tbody class="divide-y divide-white/5">
        @forelse ($contracts as $c)
          <tr class="cursor-pointer hover:bg-white/[0.04]" onclick="if (!event.target.closest('a,button')) location.href='{{ route('admin.contracts.show', $c) }}'">
            <td class="px-4 py-3"><a href="{{ route('admin.contracts.show', $c) }}" class="font-mono text-violet-200 hover:underline">{{ $c->folio }}</a></td>
            <td class="px-4 py-3">{{ $c->client->name }}</td>
            <td class="px-4 py-3 text-zinc-400">{{ $c->kindLabel() }}</td>
            <td class="px-4 py-3">@include('partials.estado', ['estado' => $c->status, 'texto' => $c->statusLabel()])</td>
            <td class="px-4 py-3 text-xs">
              @php $pr = $c->progreso(); $vg = $c->vigencia(); @endphp
              @if ($c->status === 'vigente' && $vg)
                <span class="{{ ! $vg['minimo_cumplido'] && $vg['dias_restantes'] <= 21 ? 'text-amber-200' : 'text-zinc-400' }}">{{ $vg['minimo_cumplido']
                    ? 'mes a mes · siguiente mes '.$vg['proximo_mes']->format('d/m')
                    : ($vg['modalidad'] === 'congelado' ? 'se renueva en '.$vg['dias_restantes'].' días'.($vg['renovaciones'] ? ' · renovado '.$vg['renovaciones'].'×' : '') : 'faltan '.$vg['dias_restantes'].' días de mínimo') }}</span>
              @elseif (! in_array($c->status, ['cancelado', 'borrador'], true))
                <div class="flex items-center gap-2"><div class="h-1.5 w-16 overflow-hidden rounded-full bg-white/10"><div class="h-full bg-violet-400" style="width: {{ $pr['porcentaje'] }}%"></div></div><span class="text-zinc-400">{{ $pr['porcentaje'] }} % · falta {{ mb_strtolower($pr['siguiente']['etiqueta'] ?? '') }}</span></div>
              @endif
            </td>
            <td class="px-4 py-3 text-xs text-zinc-500">
              {{ $c->updated_at->format('d/m/Y H:i') }}
              @php $sig = $pr['siguiente']['clave'] ?? null; @endphp
              @if ($c->status === 'firmado' && in_array($sig, ['ine', 'aceptado'], true))
                <a href="{{ route('admin.contracts.show', $c) }}{{ $sig === 'aceptado' ? '#aceptar' : '' }}" class="mt-1 block font-medium text-violet-300 underline">{{ $sig === 'ine' ? 'Marcar INE recibida →' : 'Aceptar →' }}</a>
              @elseif ($c->status === 'borrador')
                <a href="{{ route('admin.contracts.show', $c) }}" class="mt-1 block font-medium text-violet-300 underline">Enviar →</a>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="6" class="px-4 py-10 text-center text-zinc-500">Sin documentos.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  <div class="mt-4">{{ $contracts->links() }}</div>

@endsection
