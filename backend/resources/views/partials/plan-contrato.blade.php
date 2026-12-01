{{-- Lo que se contrata en este documento: va arriba de los pasos para que se lea primero. --}}
@php
    $planes = config('cometax.planes');
    $contrata = $contract->dato('contrata');
    $planSel = $contract->dato('plan');
    $modalidad = $contract->dato('modalidad');
    $moneda = $contract->dato('moneda', 'MXN');
    $mensualidad = $contract->dato('plan_mensualidad') ?: ($planSel && $modalidad ? ($planes[$planSel][$modalidad] ?? null) : null);
    $catalogo = collect((array) $contract->dato('_anexos', []))->firstWhere('clave', 'planes');
@endphp
<section class="mt-6 rounded-card border border-violet-400/30 bg-violet-500/[0.07] p-5">
  <div class="flex flex-wrap items-start justify-between gap-4">
    <div>
      <p class="kicker">Lo que contratas</p>
      @if ($planSel && isset($planes[$planSel]))
        <h2 class="mt-1 text-xl font-semibold">Plan {{ $planes[$planSel]['nombre'] }}
          @if (in_array($contrata, ['ambos'], true)) <span class="text-base font-normal text-zinc-300">+ servicio extra</span> @endif
        </h2>
        <p class="mt-1 text-sm text-zinc-300">
          {{ $modalidad === 'congelado' ? 'Precio congelado · 6 meses cerrados' : ($modalidad === 'mesames' ? 'Mes a mes · mínimo 3 meses' : 'Modalidad por elegir') }}
          @if ($mensualidad) · <b class="text-white">${{ number_format((float) $mensualidad, 2) }} {{ $moneda }}/mes</b>{{ $moneda === 'MXN' ? ' (IVA incluido)' : '' }} @endif
        </p>
      @elseif ($contrata === 'extra')
        <h2 class="mt-1 text-xl font-semibold">Servicio extra</h2>
        <p class="mt-1 text-sm text-zinc-300">{{ $contract->dato('extra_servicio') ?: 'El servicio se describe en tus datos.' }}</p>
      @elseif ($contract->isContract())
        <h2 class="mt-1 text-xl font-semibold">Plan por elegir</h2>
        <p class="mt-1 text-sm text-zinc-300">Lo eliges en «Tus datos», después de leer los términos. Estos son los planes vigentes:</p>
        <div class="mt-3 grid gap-2 sm:grid-cols-3">
          @foreach ($planes as $p)
            <div class="rounded-xl border border-white/10 bg-black/20 px-3 py-2 text-sm">
              <b>{{ $p['nombre'] }}</b>
              <span class="block text-xs text-zinc-400">${{ number_format($p['congelado']) }} congelado · ${{ number_format($p['mesames']) }} mes a mes · IVA incluido</span>
            </div>
          @endforeach
        </div>
      @else
        <h2 class="mt-1 text-xl font-semibold">{{ $contract->title }}</h2>
      @endif
    </div>
    @if ($catalogo)
      <a href="{{ route('client.contracts.annex', [$contract, 'planes']) }}" target="_blank" rel="noopener" class="btn h-10 shrink-0">Ver catálogo de planes (Anexo A)</a>
    @endif
  </div>
</section>
