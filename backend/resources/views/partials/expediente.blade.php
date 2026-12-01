{{--
  Expediente de un documento: avance paso a paso y, si ya hay plan con fechas, la vigencia.
  $contract, $admin (bool: muestra botones de recordatorio).
--}}
@php
    $p = $contract->progreso();
    $v = $contract->vigencia();
    $tz = 'America/Mexico_City';
    $recordatorios = $contract->events->where('event', 'recordatorio_enviado');
@endphp
<div class="grid gap-4 {{ $v && $contract->status === 'vigente' ? 'lg:grid-cols-2' : '' }}">
  <section class="card">
    <div class="flex items-center justify-between gap-3">
      <p class="kicker">Avance</p>
      <span class="text-sm text-zinc-300">{{ $p['hechos'] }} de {{ $p['total'] }} · <b class="text-white">{{ $p['porcentaje'] }} %</b></span>
    </div>
    <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full {{ $p['porcentaje'] === 100 ? 'bg-emerald-400' : 'bg-violet-400' }}" style="width: {{ $p['porcentaje'] }}%"></div></div>
    <ol class="mt-4 grid gap-1.5 text-sm sm:grid-cols-2">
      @foreach ($p['pasos'] as $paso)
        <li class="flex items-start gap-2">
          <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-[10px] {{ $paso['hecho'] ? 'bg-emerald-500/25 text-emerald-200' : 'bg-white/10 text-zinc-500' }}">{{ $paso['hecho'] ? '✓' : '' }}</span>
          <span class="{{ $paso['hecho'] ? 'text-zinc-200' : 'text-zinc-500' }}">{{ $paso['etiqueta'] }}@if ($paso['hecho'] && $paso['fecha'])<span class="ml-1 text-xs text-zinc-500">{{ $paso['fecha']->copy()->timezone($tz)->format('d/m H:i') }}</span>@endif</span>
        </li>
      @endforeach
    </ol>
    @if ($p['siguiente'] && ! in_array($contract->status, ['cancelado', 'borrador'], true))
      <p class="mt-4 rounded-xl border border-white/10 bg-white/[0.02] px-3 py-2 text-sm">Falta: <b>{{ mb_strtolower($p['siguiente']['etiqueta']) }}</b></p>
      @if ($admin && $p['siguiente']['clave'] === 'ine' && $contract->status === 'firmado')
        <div class="mt-3 flex flex-wrap items-center gap-2">
          <form method="POST" action="{{ route('admin.contracts.id-received', $contract) }}" onsubmit="return confirm('¿Ya llegó a {{ config('cometax.buzon') }} la INE de {{ $contract->signer_name }} con la leyenda del folio {{ $contract->folio }}?')">@csrf
            <button class="btn-violet h-10">✓ Ya recibí su INE por correo</button>
          </form>
          <span class="text-xs text-zinc-500">Compara la clave: <b class="text-zinc-300">{{ $contract->dato('cli_id', '—') }}</b></span>
        </div>
      @elseif ($admin && $p['siguiente']['clave'] === 'aceptado' && $contract->status === 'firmado')
        <a href="#aceptar" class="btn-violet mt-3 h-10">Aceptar contrato ↓</a>
      @endif
      @if ($admin)
        @php $tipo = in_array($p['siguiente']['clave'], ['ine'], true) ? 'ine' : (in_array($p['siguiente']['clave'], ['aceptado'], true) ? null : 'firma'); @endphp
        @if ($tipo)
          <form method="POST" action="{{ route('admin.contracts.remind', $contract) }}" class="mt-3 flex flex-wrap items-center gap-3">@csrf
            <input type="hidden" name="tipo" value="{{ $tipo }}">
            <button class="btn h-9">Recordárselo por correo</button>
            <span class="text-xs text-zinc-500">{{ $recordatorios->count() ? 'Último recordatorio: '.$recordatorios->last()->created_at->timezone($tz)->format('d/m H:i').' · '.$recordatorios->count().' en total' : 'Sin recordatorios todavía' }}. También salen solos cada 3 días (máximo 3).</span>
          </form>
        @endif
      @endif
    @endif
  </section>

  @if ($v && $contract->status === 'vigente')
    <section class="card">
      <div class="flex items-center justify-between gap-3">
        <p class="kicker">Vigencia del plan</p>
        <span class="text-sm {{ ! $v['minimo_cumplido'] && $v['dias_restantes'] <= 21 ? 'text-amber-200' : 'text-zinc-300' }}">
          @if (! $v['empezo']) Empieza el {{ $v['inicio']->format('d/m/Y') }}
          @elseif ($v['minimo_cumplido']) Mínimo cumplido · sigue mes a mes
          @else Faltan <b>{{ $v['dias_restantes'] }}</b> días{{ $v['renovaciones'] ? ' · renovado '.$v['renovaciones'].($v['renovaciones'] === 1 ? ' vez' : ' veces') : '' }}
          @endif
        </span>
      </div>
      <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full {{ ! $v['minimo_cumplido'] && $v['dias_restantes'] <= 21 ? 'bg-amber-400' : 'bg-sky-400' }}" style="width: {{ $v['porcentaje'] }}%"></div></div>
      <dl class="mt-4 grid grid-cols-2 gap-2 text-sm">
        @if ($v['modalidad'] === 'congelado')
          <div><dt class="text-zinc-500">{{ $v['renovaciones'] ? 'Periodo actual desde' : 'Inicio' }}</dt><dd>{{ $v['periodo_inicio']->format('d/m/Y') }}</dd></div>
          <div><dt class="text-zinc-500">{{ $v['renovaciones'] ? 'Periodo actual hasta' : 'Plazo congelado hasta' }}</dt><dd>{{ $v['hasta']->format('d/m/Y') }}</dd></div>
          <div class="col-span-2"><dt class="text-zinc-500">Último día para avisar que no se renueva o cambios (2 semanas antes)</dt><dd>{{ $v['aviso_limite']->format('d/m/Y') }}</dd></div>
        @elseif ($v['minimo_cumplido'])
          <div><dt class="text-zinc-500">Mínimo de 3 meses cumplido el</dt><dd>{{ $v['minimo_hasta']->format('d/m/Y') }}</dd></div>
          <div><dt class="text-zinc-500">Siguiente mes empieza</dt><dd>{{ $v['proximo_mes']->format('d/m/Y') }}</dd></div>
          <div class="col-span-2"><dt class="text-zinc-500">Último día para avisar cancelación o cambios de ese mes (2 semanas antes)</dt><dd>{{ $v['aviso_limite']->format('d/m/Y') }}</dd></div>
        @else
          <div><dt class="text-zinc-500">Inicio</dt><dd>{{ $v['inicio']->format('d/m/Y') }}</dd></div>
          <div><dt class="text-zinc-500">Mínimo hasta</dt><dd>{{ $v['hasta']->format('d/m/Y') }}</dd></div>
          <div class="col-span-2"><dt class="text-zinc-500">Último día para avisar cambios (2 semanas antes)</dt><dd>{{ $v['aviso_limite']->format('d/m/Y') }}</dd></div>
        @endif
      </dl>
      <p class="mt-3 text-xs text-zinc-500">{{ $v['modalidad'] === 'congelado'
          ? 'Al vencer se renueva solo por otros 6 meses al mismo precio, salvo aviso de cualquiera de las partes con 2 semanas. No hay que firmar nada para renovar.'
          : 'Cumplido el mínimo sigue mes a mes sin renovar nada; se cancela avisando por correo y WhatsApp 2 semanas antes del siguiente mes.' }}</p>
      @if ($admin)
        <form method="POST" action="{{ route('admin.contracts.remind', $contract) }}" class="mt-3">@csrf
          <input type="hidden" name="tipo" value="vencimiento">
          <button class="btn h-9">{{ $v['modalidad'] === 'congelado' ? 'Avisarle al cliente de la renovación' : 'Avisarle al cliente del fin del mínimo' }}</button>
        </form>
      @endif
    </section>
  @endif
</div>
