@extends('layouts.client')

@section('title', $contract->folio)

@php
    $d = fn ($k, $def = '') => old($k, $contract->dato($k, $def));
    $lock = fn ($k) => in_array($k, $bloqueados, true);
    $vistaCliente = session()->has('impersonator_consultant_id');
    $tz = 'America/Mexico_City';
    $n = 0;
@endphp

@section('client-content')

  <a href="{{ route('client.contracts') }}" class="font-mono text-[11px] uppercase tracking-widest text-zinc-500 hover:text-white">← Contratos y firmas</a>

  <div class="mt-4 flex flex-wrap items-start justify-between gap-4">
    <div>
      <p class="kicker">{{ $contract->kindLabel() }} · {{ $contract->folio }}</p>
      <h1 class="mt-2 text-2xl sm:text-3xl font-semibold tracking-tight">{{ $contract->title }}</h1>
    </div>
    @include('partials.estado', ['estado' => $contract->status, 'texto' => $contract->statusLabel()])
  </div>

  @if ($contract->status === 'rechazado' && $contract->rejected_reason)
    <div class="mt-6 rounded-card border border-amber-400/40 bg-amber-500/10 p-5 text-sm text-amber-100">
      <p class="font-medium">Antes de aceptarlo necesitamos que corrijas esto:</p>
      <p class="mt-2">{{ $contract->rejected_reason }}</p>
      <p class="mt-2 text-amber-200/70">Corrige y vuelve a firmar. Tu firma anterior queda registrada, pero sin efecto.</p>
    </div>
  @endif

  @if (! $contract->isSignable())
    {{-- ============================== Ya firmado / vigente ============================== --}}
    <div class="mt-8">@include('partials.expediente', ['contract' => $contract, 'admin' => false])</div>
    <div class="mt-8 grid gap-6 lg:grid-cols-3">
      <section class="card lg:col-span-2">
        <h2 class="kicker">Estado</h2>
        @if ($contract->status === 'vigente')
          <p class="mt-3 text-lg font-medium text-emerald-200">Firmado por las dos partes y vigente.</p>
          <p class="mt-1 text-sm text-zinc-400">CometaX lo aceptó el {{ $contract->accepted_at?->timezone($tz)->format('d/m/Y \a \l\a\s H:i') }}. Te enviamos el ejemplar final por correo.</p>
        @elseif ($contract->status === 'firmado')
          <p class="mt-3 text-lg font-medium text-sky-200">Recibimos tu firma. Lo estamos revisando.</p>
          @if ($contract->isContract())
            @php $correoIne = $contract->correoIne(); @endphp
            <div class="mt-3 rounded-xl border border-amber-400/40 bg-amber-500/10 p-4 text-sm text-amber-100">
              <p><b>Lo único que falta de tu lado:</b> si aún no lo haces, mándanos copia de tu INE por correo a {{ config('cometax.buzon') }} con el asunto «{{ $correoIne['asunto'] }}» y la leyenda «Copia exclusiva para el contrato CometaX núm. {{ $contract->folio }}». En el cuerpo del correo escribe <b>textualmente</b>:</p>
              <blockquote class="mt-3 rounded-xl border border-violet-400/40 bg-violet-500/10 px-4 py-3 text-white">«{{ $contract->fraseIne() }}»</blockquote>
              <div class="mt-3 flex flex-wrap gap-2">
                <a href="{{ $correoIne['mailto'] }}" class="btn h-9">Abrir el correo ya escrito</a>
                <a href="{{ route('client.contracts.ine-example', $contract) }}" target="_blank" rel="noopener" class="btn h-9">Ver ejemplo en PDF</a>
              </div>
              <p class="mt-2 text-xs text-amber-100/70">Solo la pedimos para dar acceso a tus datos únicamente a quien corresponde y para dejar en regla, legalmente, la propiedad y la entrega íntegra del código. No se usa para nada más.</p>
            </div>
            <p class="mt-3 text-sm text-zinc-400">En cuanto la recibamos lo aceptamos, te mandamos copia de las INE de los prestadores y te llega el ejemplar final.</p>
          @else
            <p class="mt-1 text-sm text-zinc-400">Al aceptarlo te llega por correo el ejemplar final. No tienes que hacer nada más.</p>
          @endif
        @else
          <p class="mt-3 text-lg font-medium text-zinc-300">Este documento está cancelado.</p>
        @endif

        <ol class="mt-6 space-y-3 border-l border-white/10 pl-5 text-sm">
          @foreach ([
              ['Enviado por CometaX', $contract->sent_at],
              ['Lo firmaste ('.($contract->signature_method === 'pdf' ? 'PDF subido' : 'firma trazada').')', $contract->signed_at],
              ['Aceptado por CometaX', $contract->accepted_at],
          ] as [$t, $f])
            <li class="relative">
              <span class="absolute -left-[26px] top-1 h-2.5 w-2.5 rounded-full {{ $f ? 'bg-violet-400' : 'bg-white/15' }}"></span>
              <span class="{{ $f ? 'text-white' : 'text-zinc-500' }}">{{ $t }}</span>
              <span class="ml-2 text-xs text-zinc-500">{{ $f?->timezone($tz)->format('d/m/Y H:i') ?? 'pendiente' }}</span>
            </li>
          @endforeach
        </ol>
      </section>

      <section class="card">
        <h2 class="kicker">Descargas</h2>
        <div class="mt-4 space-y-2">
          @if ($contract->final_path)
            <a href="{{ route('client.contracts.download', [$contract, 'final']) }}" class="btn-pri w-full">Ejemplar final (PDF)</a>
          @endif
          @if ($contract->signed_path)
            <a href="{{ route('client.contracts.download', [$contract, 'firmado']) }}" class="btn w-full">Lo que firmé</a>
          @endif
          @if ($contract->uploaded_pdf_path)
            <a href="{{ route('client.contracts.download', [$contract, 'subido']) }}" class="btn w-full">PDF que subí</a>
          @endif
          <a href="{{ route('client.contracts.download', [$contract, 'enviado']) }}" class="btn w-full">Original enviado</a>
        </div>
        <p class="mt-5 text-xs text-zinc-500">Cada hoja trae un código y un QR. Cualquiera puede comprobar que el PDF no cambió en <a class="text-violet-300 underline" href="{{ route('verify.show') }}">cometax.click/panel/verificar</a>.</p>
        @if ($contract->currentSha256())
          <p class="mt-3 break-all font-mono text-[10px] text-zinc-500">SHA-256 {{ $contract->currentSha256() }}</p>
        @endif
      </section>
    </div>

  @else
    {{-- ============================== Pasos para firmar ============================== --}}
    @include('partials.plan-contrato')

    <ol class="mt-6 grid gap-2 sm:grid-cols-{{ count($pasos) }}">
      @foreach ($pasos as $k => $label)
        @php $n++; $activo = $k === $paso; $hecho = array_search($k, array_keys($pasos)) < array_search($paso, array_keys($pasos)); @endphp
        <li>
          <a href="{{ in_array($k, $alcanzables, true) ? route('client.contracts.show', [$contract, 'paso' => $k]) : '#' }}"
             class="flex items-center gap-3 rounded-card border px-4 py-3 transition {{ $activo ? 'border-violet-400/60 bg-violet-500/15' : 'border-white/10 bg-white/[0.02] hover:border-white/25' }}">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold {{ $activo ? 'bg-violet-500 text-white' : ($hecho ? 'bg-emerald-500/20 text-emerald-200' : 'bg-white/10 text-zinc-400') }}">{{ $hecho ? '✓' : $n }}</span>
            <span class="text-sm {{ $activo ? 'text-white font-medium' : 'text-zinc-400' }}">{{ $label }}</span>
          </a>
        </li>
      @endforeach
    </ol>

    @if ($vistaCliente)
      <div class="mt-6 rounded-card border border-amber-400/40 bg-amber-500/10 p-4 text-sm text-amber-100">
        Estás viendo el portal como cliente. Puedes revisar todo, pero <b>guardar datos y firmar solo lo puede hacer el cliente</b> desde su cuenta: una firma hecha por CometaX en su nombre no valdría.
      </div>
    @endif

    @if ($paso === 'datos')
      {{-- ------------------------------ 1. Datos ------------------------------ --}}
      <form method="POST" action="{{ route('client.contracts.data', $contract) }}" class="mt-8 space-y-6" id="form-datos">
        @csrf @method('PUT')
        <p class="text-sm text-zinc-400">Llena solo lo tuyo. Lo que ya pactaste con CometaX aparece fijo. Todo esto se imprime en la carátula del contrato; puedes cambiarlo hasta que firmes. Tratamos estos datos como dice el <a href="{{ route('privacy') }}" target="_blank" class="text-violet-300 underline">aviso de privacidad</a>.</p>

        <section class="card space-y-5">
          <div>
            <h2 class="text-lg font-semibold">¿Quién contrata?</h2>
            <p class="hint">Tal como aparece en tu constancia de situación fiscal.</p>
          </div>
          <div class="grid gap-2 sm:grid-cols-2">
            <label class="opt"><input type="radio" name="cli_tipo" value="moral" class="accent-violet-500" @checked($d('cli_tipo') === 'moral')> Empresa (persona moral)</label>
            <label class="opt"><input type="radio" name="cli_tipo" value="fisica" class="accent-violet-500" @checked($d('cli_tipo') === 'fisica')> Persona física con actividad empresarial</label>
          </div>
          <div class="grid gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2"><label class="lbl">Razón social o nombre completo</label><input name="cli_nombre" value="{{ $d('cli_nombre', $contract->client->name) }}" class="inp" required></div>
            <div><label class="lbl">RFC</label><input name="cli_rfc" value="{{ $d('cli_rfc') }}" class="inp uppercase" maxlength="13" required></div>
            <div class="sm:col-span-3"><label class="lbl">Domicilio</label><input name="cli_domicilio" value="{{ $d('cli_domicilio') }}" class="inp" placeholder="Calle, número, colonia, C.P., alcaldía o municipio, estado" required></div>
            <div><label class="lbl">Quién firma</label><input name="cli_firmante" value="{{ $d('cli_firmante', auth()->user()->name) }}" class="inp" required></div>
            <div class="sm:col-span-2"><label class="lbl">Cargo</label><input name="cli_cargo" value="{{ $d('cli_cargo') }}" class="inp" placeholder="Director general, dueño…" required></div>
          </div>

          {{-- Identificación: tipo y número en dos campos visibles; la clave se valida al escribir. --}}
          <div class="grid gap-4 rounded-xl border border-white/10 bg-white/[0.02] p-4 sm:grid-cols-3">
            <div>
              <label class="lbl" for="cli_id_tipo">Identificación de quien firma</label>
              <select id="cli_id_tipo" name="cli_id_tipo" class="inp">
                <option value="ine" @selected($d('cli_id_tipo', 'ine') === 'ine')>INE</option>
                <option value="pasaporte" @selected($d('cli_id_tipo') === 'pasaporte')>Pasaporte</option>
              </select>
            </div>
            <div class="sm:col-span-2">
              <label class="lbl" for="cli_id_numero" data-id-etiqueta>Clave de elector</label>
              <input id="cli_id_numero" name="cli_id_numero" value="{{ $d('cli_id_numero') }}" class="inp font-mono uppercase tracking-wider"
                     maxlength="18" autocomplete="off" spellcheck="false" required placeholder="Ej. ABCDEF01020304H500">
              <p class="hint" data-id-ayuda>18 caracteres: 6 letras, 8 números, H o M y 3 números. Viene en el frente de tu INE, junto a «CLAVE DE ELECTOR».</p>
              <p class="mt-1 text-xs" data-id-estado></p>
            </div>
            <p class="sm:col-span-3 text-xs text-zinc-500">No subes la credencial aquí: al firmar te pedimos mandarla por correo con el folio del contrato.</p>
          </div>
          <div data-si="cli_tipo=moral" class="grid gap-4 sm:grid-cols-4 rounded-xl border border-white/10 p-4">
            <p class="sm:col-span-4 text-xs text-zinc-400">Solo empresa: datos del acta constitutiva y del poder de quien firma.</p>
            <div><label class="lbl">Escritura núm.</label><input name="cli_escritura" value="{{ $d('cli_escritura') }}" class="inp"></div>
            <div><label class="lbl">Fecha</label><input type="date" name="cli_escritura_fecha" value="{{ $d('cli_escritura_fecha') }}" class="inp"></div>
            <div><label class="lbl">Notario y ciudad</label><input name="cli_notario" value="{{ $d('cli_notario') }}" class="inp"></div>
            <div><label class="lbl">Poder (si es otro)</label><input name="cli_poder" value="{{ $d('cli_poder') }}" class="inp"></div>
          </div>
        </section>

        <section class="card space-y-5">
          <h2 class="text-lg font-semibold">¿Cómo te avisamos?</h2>
          <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="lbl">Correo para avisos del contrato</label><input type="email" name="cli_correo" value="{{ $d('cli_correo', auth()->user()->email) }}" class="inp" required><p class="hint">Todo lo formal (cambios, pagos, cancelación) va a este correo.</p></div>
            <div><label class="lbl">Contacto de emergencia (opcional)</label><input name="cli_emergencia" value="{{ $d('cli_emergencia') }}" class="inp" placeholder="Nombre y WhatsApp"></div>
          </div>
        </section>

        <section class="card space-y-5">
          <h2 class="text-lg font-semibold">¿Qué contratas?</h2>
          @if ($lock('contrata') && $lock('plan'))
            <div class="rounded-xl border border-white/10 bg-white/[0.02] p-4 text-sm">
              <p class="text-zinc-400">Ya lo pactaste con CometaX:</p>
              <p class="mt-1 text-white">
                {{ ['plan' => 'Plan mensual', 'extra' => 'Servicio extra', 'ambos' => 'Plan mensual y servicio extra'][$contract->dato('contrata')] ?? '' }}
                @if ($contract->dato('plan')) · {{ $planes[$contract->dato('plan')]['nombre'] ?? '' }} @endif
                @if ($contract->dato('modalidad')) · {{ $contract->dato('modalidad') === 'congelado' ? 'precio congelado 6 meses' : 'mes a mes' }} @endif
                @if ($contract->dato('plan_mensualidad')) · ${{ number_format((float) $contract->dato('plan_mensualidad')) }} {{ $contract->dato('moneda', 'MXN') }} al mes con IVA @endif
              </p>
            </div>
          @endif
          <div class="grid gap-2 sm:grid-cols-3 {{ $lock('contrata') ? 'hidden' : '' }}">
            @foreach (['plan' => 'Un plan mensual', 'extra' => 'Un proyecto o servicio extra', 'ambos' => 'Las dos cosas'] as $v => $t)
              <label class="opt"><input type="radio" name="contrata" value="{{ $v }}" class="accent-violet-500" @checked($d('contrata') === $v) @disabled($lock('contrata'))> {{ $t }}</label>
            @endforeach
          </div>
          @if ($lock('contrata'))<input type="hidden" name="contrata" value="{{ $contract->dato('contrata') }}">@endif

          <div data-si="contrata=plan,ambos" class="space-y-5">
            <div class="grid gap-2 sm:grid-cols-3 {{ $lock('plan') ? 'hidden' : '' }}">
              @foreach ($planes as $k => $p)
                <label class="opt flex-col !items-start">
                  <span class="flex items-center gap-2"><input type="radio" name="plan" value="{{ $k }}" class="accent-violet-500" @checked($d('plan') === $k) @disabled($lock('plan'))> <b>{{ $p['nombre'] }}</b></span>
                  <span class="text-xs text-zinc-400">${{ number_format($p['congelado']) }} congelado · ${{ number_format($p['mesames']) }} mes a mes (IVA incluido)</span>
                </label>
              @endforeach
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
              <div class="{{ $lock('modalidad') ? 'hidden' : '' }}">
                <span class="lbl">Modalidad</span>
                <div class="mt-2 grid gap-2">
                  <label class="opt"><input type="radio" name="modalidad" value="congelado" class="accent-violet-500" @checked($d('modalidad') === 'congelado')> Precio congelado · 6 meses cerrados</label>
                  <label class="opt"><input type="radio" name="modalidad" value="mesames" class="accent-violet-500" @checked($d('modalidad') === 'mesames')> Mes a mes · mínimo 3 meses</label>
                </div>
              </div>
              <div class="{{ $lock('pago') ? 'hidden' : '' }}">
                <span class="lbl">Cada mensualidad se paga</span>
                <div class="mt-2 grid gap-2">
                  <label class="opt"><input type="radio" name="pago" value="prepago" class="accent-violet-500" @checked($d('pago') === 'prepago')> Por adelantado</label>
                  <label class="opt"><input type="radio" name="pago" value="30" class="accent-violet-500" @checked((string) $d('pago') === '30')> A 30 días de iniciado el mes</label>
                </div>
              </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
              <div><label class="lbl">Fecha de inicio</label><input type="date" name="plan_inicio" value="{{ $d('plan_inicio') }}" class="inp" @disabled($lock('plan_inicio'))></div>
              <div><label class="lbl">Día de pago (1 a 28)</label><input type="number" min="1" max="28" name="plan_dia_pago" value="{{ $d('plan_dia_pago') }}" class="inp" @disabled($lock('plan_dia_pago'))></div>
              <div><label class="lbl">Mensualidades adelantadas (opcional)</label><input name="plan_adelantadas" value="{{ $d('plan_adelantadas') }}" class="inp"></div>
            </div>
          </div>
          <div data-si="contrata=extra,ambos">
            <label class="lbl">Servicio extra o proyecto</label>
            <input name="extra_servicio" value="{{ $d('extra_servicio') }}" class="inp" @disabled($lock('extra_servicio'))>
            <p class="hint">El detalle (alcance, fechas y precio) va en su orden de servicio, que también firmas aquí.</p>
          </div>
        </section>

        <section class="card space-y-5">
          <h2 class="text-lg font-semibold">Facturación</h2>
          <div class="grid gap-2 sm:grid-cols-2">
            <label class="opt"><input type="radio" name="factura" value="si" class="accent-violet-500" @checked($d('factura') === 'si')> Sí, necesito factura (CFDI)</label>
            <label class="opt"><input type="radio" name="factura" value="no" class="accent-violet-500" @checked($d('factura') === 'no')> No necesito factura</label>
          </div>
          <div data-si="factura=si" class="grid gap-4 sm:grid-cols-4">
            <div><label class="lbl">Régimen fiscal</label><input name="fac_regimen" value="{{ $d('fac_regimen') }}" class="inp" placeholder="601 General de Ley"></div>
            <div><label class="lbl">C.P. fiscal</label><input name="fac_cp" value="{{ $d('fac_cp') }}" class="inp" maxlength="5"></div>
            <div><label class="lbl">Uso de CFDI</label><input name="fac_uso" value="{{ $d('fac_uso') }}" class="inp" placeholder="G03 Gastos en general"></div>
            <div><label class="lbl">Correo para facturas</label><input type="email" name="fac_correo" value="{{ $d('fac_correo') }}" class="inp"></div>
          </div>
        </section>

        <section class="card space-y-5">
          <div>
            <h2 class="text-lg font-semibold">Datos personales e información</h2>
            <p class="hint">Quién de tu lado da instrucciones sobre datos personales y recibe avisos de seguridad (Anexo D).</p>
          </div>
          <div class="grid gap-4 sm:grid-cols-3">
            <div><label class="lbl">Nombre</label><input name="priv_nombre" value="{{ $d('priv_nombre') }}" class="inp" required></div>
            <div><label class="lbl">Correo</label><input type="email" name="priv_correo" value="{{ $d('priv_correo') }}" class="inp" required></div>
            <div><label class="lbl">WhatsApp</label><input name="priv_whatsapp" value="{{ $d('priv_whatsapp') }}" class="inp"></div>
          </div>
          <div>
            <span class="lbl">¿Tus sistemas tratan datos sensibles (salud, biométricos, financieros o de menores)?</span>
            <div class="mt-2 grid gap-2 sm:grid-cols-3">
              @foreach (['si' => 'Sí', 'no' => 'No', 'nosabe' => 'No lo sé'] as $v => $t)
                <label class="opt"><input type="radio" name="sensibles" value="{{ $v }}" class="accent-violet-500" @checked($d('sensibles') === $v)> {{ $t }}</label>
              @endforeach
            </div>
          </div>
        </section>

        <section class="card" data-si="contrata=plan,ambos">
          <div>
            <h2 class="text-lg font-semibold">Contactos, sistemas y proyectos</h2>
            <p class="hint">Quién más puede pedir cosas a CometaX, qué sistemas cubre el plan y qué proyectos quieres primero. Llena <b class="text-zinc-300">al menos un contacto y un proyecto</b> (los marcados con *).</p>
          </div>
          <label class="mt-4 flex items-start gap-3 rounded-xl border border-white/10 bg-white/[0.02] px-4 py-3 text-sm text-zinc-300">
            <input type="checkbox" name="omitir_anexos" value="1" class="mt-1 accent-violet-500" data-omitir @checked(old('omitir_anexos', $contract->dato('_omitio_anexos')))>
            <span>Omitir por ahora: no aplica o lo mandaré después por correo a {{ config('cometax.buzon') }}. <span class="text-zinc-500">En el contrato estos renglones salen cancelados; cualquier contacto o proyecto se agrega después por correo.</span></span>
          </label>
          <div class="mt-6 space-y-6 overflow-x-auto" data-anexos>
            <div>
              <p class="lbl">Contactos autorizados (Anexo D)</p>
              @foreach (range(1, 5) as $i)
                <div class="mt-2 grid min-w-[640px] grid-cols-12 gap-2">
                  <input name="d{{ $i }}_nombre" value="{{ $d("d{$i}_nombre") }}" placeholder="Nombre{{ $i === 1 ? ' *' : '' }}" class="inp !mt-0 col-span-3" @if ($i === 1) data-obligatorio @endif>
                  <input name="d{{ $i }}_puesto" value="{{ $d("d{$i}_puesto") }}" placeholder="Puesto" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2">
                  <input name="d{{ $i }}_correo" value="{{ $d("d{$i}_correo") }}" placeholder="Correo{{ $i === 1 ? ' *' : '' }}" class="inp !mt-0 col-span-3" @if ($i === 1) data-obligatorio @endif>
                  <input name="d{{ $i }}_whatsapp" value="{{ $d("d{$i}_whatsapp") }}" placeholder="WhatsApp" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2">
                  <select name="d{{ $i }}_autoriza" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2" @if ($i === 1) data-obligatorio @endif><option value="">Autoriza{{ $i === 1 ? ' *' : '' }}</option>@foreach (config('cometax.opciones_anexos.autoriza') as $v => $t)<option value="{{ $v }}" @selected((string) $d("d{$i}_autoriza") === (string) $v)>{{ $t }}</option>@endforeach</select>
                </div>
              @endforeach
            </div>
            <div>
              <p class="lbl">Sistemas cubiertos (Anexo E) · sin contraseñas ni accesos</p>
              @foreach (range(1, 6) as $i)
                <div class="mt-2 grid min-w-[640px] grid-cols-12 gap-2">
                  <input name="e{{ $i }}_nombre" value="{{ $d("e{$i}_nombre") }}" placeholder="Sistema" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2">
                  <input name="e{{ $i }}_funcion" value="{{ $d("e{$i}_funcion") }}" placeholder="Qué hace" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2">
                  <input name="e{{ $i }}_tecnologia" value="{{ $d("e{$i}_tecnologia") }}" placeholder="Tecnología" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2">
                  <input name="e{{ $i }}_hosting" value="{{ $d("e{$i}_hosting") }}" placeholder="Dónde vive" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2">
                  <select name="e{{ $i }}_entornos" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2" ><option value="">Entornos</option>@foreach (config('cometax.opciones_anexos.entornos') as $v => $t)<option value="{{ $v }}" @selected((string) $d("e{$i}_entornos") === (string) $v)>{{ $t }}</option>@endforeach</select>
                  <select name="e{{ $i }}_criticidad" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2" ><option value="">Importancia</option>@foreach (config('cometax.opciones_anexos.criticidad') as $v => $t)<option value="{{ $v }}" @selected((string) $d("e{$i}_criticidad") === (string) $v)>{{ $t }}</option>@endforeach</select>
                </div>
              @endforeach
            </div>
            <div>
              <p class="lbl">Proyectos vigentes, en orden de prioridad (Anexo I)</p>
              @foreach (range(1, 5) as $i)
                <div class="mt-2 grid min-w-[640px] grid-cols-12 gap-2">
                  <input name="i{{ $i }}_proyecto" value="{{ $d("i{$i}_proyecto") }}" placeholder="Proyecto{{ $i === 1 ? ' *' : '' }}" class="inp !mt-0 col-span-3" @if ($i === 1) data-obligatorio @endif>
                  <input name="i{{ $i }}_objetivo" value="{{ $d("i{$i}_objetivo") }}" placeholder="Qué debe lograr{{ $i === 1 ? ' *' : '' }}" class="inp !mt-0 col-span-5" @if ($i === 1) data-obligatorio @endif>
                  <select name="i{{ $i }}_prioridad" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2" ><option value="">Prioridad</option>@foreach (config('cometax.opciones_anexos.prioridad') as $v => $t)<option value="{{ $v }}" @selected((string) $d("i{$i}_prioridad") === (string) $v)>{{ $t }}</option>@endforeach</select>
                  <select name="i{{ $i }}_estado" class="inp !mt-0 !pl-2.5 !pr-1 col-span-2" ><option value="">Estado</option>@foreach (config('cometax.opciones_anexos.estado') as $v => $t)<option value="{{ $v }}" @selected((string) $d("i{$i}_estado") === (string) $v)>{{ $t }}</option>@endforeach</select>
                </div>
              @endforeach
            </div>
          </div>
        </section>

        <section class="card space-y-5">
          <h2 class="text-lg font-semibold">Últimos dos</h2>
          <div>
            <span class="lbl">¿Podemos mencionarte como cliente o mostrar el trabajo en nuestro portafolio?</span>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
              <label class="opt"><input type="radio" name="portafolio" value="si" class="accent-violet-500" @checked($d('portafolio') === 'si')> Sí</label>
              <label class="opt"><input type="radio" name="portafolio" value="no" class="accent-violet-500" @checked($d('portafolio') === 'no')> No</label>
            </div>
          </div>
          <div class="sm:w-1/2">
            <span class="lbl">Tribunales competentes</span>
            <p class="mt-2 rounded-xl border border-white/10 bg-white/[0.02] px-4 py-2.5 text-sm text-zinc-300">{{ config('cometax.jurisdiccion') }} <span class="text-xs text-zinc-500">· fijo en todos los contratos</span></p>
          </div>
        </section>

        <div class="flex flex-wrap items-center justify-end gap-3">
          <p class="text-xs text-zinc-500">Todavía no firmas nada: el siguiente paso es revisar el documento ya con tus datos.</p>
          <button class="btn-violet" @disabled($vistaCliente)>Guardar y revisar →</button>
        </div>
      </form>

    @elseif ($paso === 'revisar')
      {{-- ------------------------------ 2. Revisar ------------------------------ --}}
      <div class="mt-8 grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
          @include('partials.lector-pdf', ['url' => route('client.contracts.preview', $contract), 'id' => 'documento', 'alto' => 'h-[78vh]'])
        </section>
        <aside class="space-y-4">
          <div class="card text-sm">
            <h2 class="text-lg font-semibold">Léelo completo</h2>
            <ul class="mt-3 space-y-2 text-zinc-300">
              <li>• Así queda el documento con tus datos. La marca «vista previa» desaparece al firmar.</li>
              @if ($contract->isContract())
                <li>• CometaX ya lo firmó: las dos firmas de LOS PRESTADORES vienen en la última hoja.</li>
              @endif
              <li>• Para continuar tienes que llegar <b>hasta la última hoja</b>. Queda registrado en la constancia.</li>
              <li>• Al firmar, tu rúbrica va al margen de <b>cada hoja</b> (también de los términos, que se anexan como Anexo G).</li>
            </ul>
            @if ($contract->isContract())
              <a href="{{ route('client.contracts.show', [$contract, 'paso' => 'datos']) }}" class="btn mt-4 w-full">Corregir mis datos</a>
            @endif
          </div>
          @if ($documentoLeido)
            <p class="rounded-xl border border-emerald-400/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-200">Ya lo leíste hasta el final.</p>
            <a href="{{ route('client.contracts.show', [$contract, 'paso' => 'firmar']) }}" class="btn-violet w-full h-12">Continuar →</a>
          @else
            <form method="POST" action="{{ route('client.contracts.doc-read', $contract) }}" class="card space-y-4">
              @csrf
              <input type="hidden" name="segundos" data-lectura-segundos="documento">
              <input type="hidden" name="paginas" data-lectura-paginas="documento">
              <label class="flex items-start gap-3 text-sm text-zinc-300">
                <input type="checkbox" name="lei_documento" value="1" class="mt-1 accent-violet-500 opacity-50" disabled data-requiere-lectura="documento">
                <span>Leí el documento completo y mis datos están bien.</span>
              </label>
              <button class="btn-violet h-12 w-full opacity-50" disabled data-requiere-lectura="documento" @disabled($vistaCliente)>Continuar →</button>
              <p class="text-xs text-zinc-500">Se habilita al llegar a la última hoja.</p>
            </form>
          @endif
          <p class="text-xs text-zinc-500">¿Algo no te cuadra? <a href="{{ route('client.messages') }}" class="text-violet-300 underline">Escríbenos</a> antes de firmar.</p>
        </aside>
      </div>

    @elseif ($paso === 'terminos')
      {{-- ------------------------------ Términos (lectura obligatoria) ------------------------------ --}}
      <div class="mt-8 grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
          @include('partials.lector-pdf', ['url' => route('client.terms.pdf', $terms), 'id' => 'terminos'])
        </section>
        <aside class="space-y-4">
          <div class="card text-sm">
            <h2 class="text-lg font-semibold">Términos y condiciones v{{ $terms->version }}</h2>
            <p class="mt-2 text-zinc-300">Son la versión vigente y forman parte de tu {{ mb_strtolower($contract->kindLabel()) }} (Anexo G). Es el <b>primer paso</b>: léelos <b>hasta el final</b> antes de llenar tus datos.</p>
            <p class="mt-2 text-zinc-400">Aplican a todos los planes ({{ collect(config('cometax.planes'))->pluck('nombre')->implode(', ') }}); lo que cambia de un plan a otro (horas, alcance y precio) viene en el catálogo de planes, arriba.</p>
            <ul class="mt-3 space-y-1.5 text-zinc-400">
              <li>• Qué incluye y qué no incluye tu plan.</li>
              <li>• Cómo y cuándo se paga, y qué pasa si hay atraso.</li>
              <li>• Cómo cancelar y cómo cambian los precios.</li>
              <li>• Datos personales, seguridad y responsabilidades.</li>
            </ul>
            @if ($terminosLeidos)
              <p class="mt-4 rounded-xl border border-emerald-400/30 bg-emerald-500/10 px-3 py-2 text-emerald-200">Ya los leíste hasta el final y los aceptaste para {{ $contract->folio }}.</p>
            @endif
          </div>
          @if ($terminosLeidos)
            <a href="{{ route('client.contracts.show', [$contract, 'paso' => $contract->isContract() ? 'datos' : 'revisar']) }}" class="btn-violet h-12 w-full">Continuar →</a>
          @else
            <form method="POST" action="{{ route('client.contracts.terms-read', $contract) }}" class="card space-y-4">
              @csrf
              <input type="hidden" name="segundos" data-lectura-segundos="terminos">
              <input type="hidden" name="paginas" data-lectura-paginas="terminos">
              <label class="flex items-start gap-3 text-sm text-zinc-300">
                <input type="checkbox" name="lei_terminos" value="1" class="mt-1 accent-violet-500 opacity-50" disabled data-requiere-lectura="terminos">
                <span><b class="text-white">Confirmo que leí completos y acepto</b> los Términos y condiciones v{{ $terms->version }}, a los que queda ligado {{ $contract->isContract() ? 'el contrato' : 'el documento' }} <b class="text-white">{{ $contract->folio }}</b> como su Anexo G.</span>
              </label>
              <button class="btn-violet h-12 w-full opacity-50" disabled data-requiere-lectura="terminos" @disabled($vistaCliente)>Acepto y continúo →</button>
              <p class="text-xs text-zinc-500">Se habilita al llegar a la última página. Tu aceptación queda registrada en la constancia de tu firma.</p>
            </form>
          @endif
        </aside>
      </div>

    @else
      {{-- ------------------------------ 3. Firmar ------------------------------ --}}
      @if (! $puedeFirmar)
        <div class="mt-8 card text-sm text-zinc-300">Solo el administrador de la cuenta de tu empresa puede firmar. Pídele que entre al portal con su usuario.</div>
      @else
        <form method="POST" action="{{ route('client.contracts.sign', $contract) }}" enctype="multipart/form-data" class="mt-8 grid gap-6 lg:grid-cols-3" id="form-firma">
          @csrf
          <input type="hidden" name="metodo" id="metodo" value="{{ old('metodo', 'trazo') }}">
          <input type="hidden" name="firma_png" id="firma_png">

          <div class="space-y-6 lg:col-span-2">
            <section class="card">
              <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">1. Tu firma</h2>
                <div class="inline-flex rounded-control border border-white/15 p-1 text-sm">
                  <button type="button" data-metodo="trazo" class="rounded-control px-4 py-1.5">Dibujarla aquí</button>
                  <button type="button" data-metodo="pdf" class="rounded-control px-4 py-1.5">Subir PDF firmado</button>
                </div>
              </div>

              <div data-panel="trazo" class="mt-5">
                <p class="text-sm text-zinc-400">Firma con el mouse, el trackpad o el dedo, igual que en papel.</p>
                <div class="relative mt-3 rounded-2xl border border-dashed border-white/25 bg-white">
                  <canvas id="lienzo" class="block h-52 w-full touch-none rounded-2xl"></canvas>
                  <div class="pointer-events-none absolute inset-x-8 bottom-12 border-b border-zinc-300"></div>
                  <span class="pointer-events-none absolute bottom-4 left-8 text-xs text-zinc-400">{{ $contract->dato('cli_firmante', auth()->user()->name) }}</span>
                </div>
                <div class="mt-3 flex items-center justify-between">
                  <span id="lienzo-estado" class="text-xs text-zinc-500">Aún no has firmado.</span>
                  <button type="button" id="borrar" class="btn h-9">Borrar y repetir</button>
                </div>

                @if ($contract->isContract())
                  {{-- Testigo opcional: firma en el mismo acto y en este mismo portal. --}}
                  <div class="mt-6 rounded-2xl border border-white/10 bg-white/[0.02] p-4">
                    <label class="flex items-start gap-3 text-sm text-zinc-300">
                      <input type="checkbox" name="con_testigo" value="1" id="con_testigo" class="mt-1 accent-violet-500" @checked(old('con_testigo'))>
                      <span><b class="text-white">Agregar un testigo</b> (opcional). Firma aquí mismo, junto a ti. Si no lo agregas, la línea «Testigo» sale cancelada.</span>
                    </label>
                    <div id="bloque-testigo" class="mt-4 hidden space-y-3">
                      <div>
                        <label class="lbl" for="testigo_nombre">Nombre completo del testigo</label>
                        <input id="testigo_nombre" name="testigo_nombre" value="{{ old('testigo_nombre') }}" maxlength="150" class="inp @error('testigo_nombre') !border-red-400 @enderror" placeholder="Nombre y apellidos">
                        @error('testigo_nombre') <p class="mt-1 text-xs text-red-300">{{ $message }}</p> @enderror
                      </div>
                      <div class="relative rounded-2xl border border-dashed border-white/25 bg-white">
                        <canvas id="lienzo-testigo" class="block h-40 w-full touch-none rounded-2xl"></canvas>
                        <div class="pointer-events-none absolute inset-x-8 bottom-10 border-b border-zinc-300"></div>
                        <span class="pointer-events-none absolute bottom-3 left-8 text-xs text-zinc-400">Testigo</span>
                      </div>
                      <div class="flex items-center justify-between">
                        <span id="lienzo-testigo-estado" class="text-xs text-zinc-500">El testigo aún no firma.</span>
                        <button type="button" id="borrar-testigo" class="btn h-9">Borrar y repetir</button>
                      </div>
                      @error('testigo_png') <p class="text-xs text-red-300">{{ $message }}</p> @enderror
                      <input type="hidden" name="testigo_png" id="testigo_png">
                    </div>
                  </div>
                @endif
              </div>

              <div data-panel="pdf" class="mt-5 hidden space-y-3 text-sm">
                <p class="text-zinc-400">Úsalo si prefieres firmar en papel y escanearlo, o con tu e.firma del SAT.</p>
                <ol class="list-decimal space-y-1 pl-5 text-zinc-300">
                  <li><a class="text-violet-300 underline" href="{{ route('client.contracts.preview', [$contract, 'modo' => 'firmar']) }}">Descarga tu copia para firmar</a> (ya trae tus datos).</li>
                  <li>Fírmala en la línea «EL CLIENTE» y rubrica cada hoja al margen. Si firma un testigo, que lo haga en su línea con su nombre; si no, táchala.</li>
                  <li>Súbela aquí completa, en un solo PDF.</li>
                </ol>
                <input type="file" name="pdf_firmado" accept="application/pdf" class="block w-full text-sm text-zinc-300 file:mr-4 file:rounded-control file:border-0 file:bg-white file:px-4 file:py-2 file:text-sm file:font-semibold file:text-black">
                <p class="hint">CometaX compara lo que subes contra el original antes de aceptarlo.</p>
              </div>
            </section>

            @if ($contract->isContract())
              @php
                $fraseIne = $contract->fraseIne();
                $correoIne = $contract->correoIne($contract->dato('cli_firmante', auth()->user()->name));
              @endphp
              <section class="card">
                <h2 class="text-lg font-semibold">2. Tu INE, por correo</h2>
                <p class="mt-1 text-sm text-zinc-400">Por seguridad <b class="text-zinc-200">no guardamos tu credencial en el portal</b>. Mándanos una copia por correo (Anexo H del contrato):</p>
                <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm text-zinc-300">
                  <li>Toma foto o escanea tu INE por ambos lados.</li>
                  <li>Escríbele encima, sin tapar foto ni datos: <b>«Copia exclusiva para el contrato CometaX núm. {{ $contract->folio }} — fecha {{ now($tz)->format('d/m/Y') }}»</b>.</li>
                  <li>Envíala a <b>{{ config('cometax.buzon') }}</b> con el asunto «<b>{{ $correoIne['asunto'] }}</b>».</li>
                  <li>En el cuerpo del correo escribe <b>textualmente</b>:</li>
                </ol>
                <blockquote class="mt-3 rounded-xl border border-violet-400/40 bg-violet-500/10 px-4 py-3 text-sm text-white">«{{ $fraseIne }}»</blockquote>
                <p class="hint mt-2">Así queda por escrito, desde tu correo, que leíste el contrato, aceptas los términos y nos entregas tu identificación para este folio. El botón de abajo ya trae el texto.</p>
                <div class="mt-4 flex flex-wrap gap-2">
                  <a href="{{ $correoIne['mailto'] }}" class="btn">Abrir el correo ya escrito</a>
                  <a href="{{ route('client.contracts.ine-example', $contract) }}" target="_blank" rel="noopener" class="btn">Ver ejemplo en PDF</a>
                </div>
                <p class="hint mt-3"><b class="text-zinc-300">Para qué la pedimos:</b> solo para dar acceso a tus datos y sistemas únicamente a quien corresponde, y para dejar en regla, legalmente, la propiedad del código y su entrega íntegra a ti. No se usa para nada más.</p>
                <p class="hint mt-3">Puedes firmar ahora y mandarla en seguida: aceptamos el contrato cuando la recibimos. Al aceptarlo te enviamos copia de las INE de los dos prestadores.</p>
              </section>
            @endif

            <section class="card space-y-3">
              <h2 class="text-lg font-semibold">{{ $contract->isContract() ? '3' : '2' }}. Confirma</h2>
              <label class="flex items-start gap-3 text-sm text-zinc-300"><input type="checkbox" name="acepto_leer" value="1" class="mt-1 accent-violet-500" @checked(old('acepto_leer'))>
                <span>Leí completo «{{ $contract->title }}»{{ $terms ? ' y los Términos y condiciones v'.$terms->version.' (los leíste hasta el final en el primer paso)' : '' }}, y los datos que capturé son verdaderos.</span></label>
              <label class="flex items-start gap-3 text-sm text-zinc-300"><input type="checkbox" name="acepto_firma" value="1" class="mt-1 accent-violet-500" @checked(old('acepto_firma'))>
                <span>Acepto firmar por medios electrónicos y reconozco que esta firma vale igual que mi firma autógrafa (arts. 89 y 93 del Código de Comercio y 1803 y 1834 bis del Código Civil Federal).</span></label>
            </section>
          </div>

          <aside class="space-y-4">
            <section class="card">
              <h2 class="text-lg font-semibold">Código de tu correo</h2>
              <p class="mt-1 text-sm text-zinc-400">Para confirmar que eres tú, te mandamos un código a <b class="text-white">{{ auth()->user()->email }}</b>.</p>
              <button type="button" id="pedir-codigo" class="btn mt-4 w-full" @disabled($vistaCliente)>Enviarme el código</button>
              <p id="codigo-msg" class="mt-2 text-xs text-zinc-400"></p>
              <label class="lbl mt-4">Código de 6 dígitos</label>
              <input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="inp text-center text-2xl tracking-[0.5em]" placeholder="······">
            </section>
            <button class="btn-violet h-12 w-full" @disabled($vistaCliente)>Firmar {{ mb_strtolower($contract->kindLabel()) }}</button>
            <p class="text-xs text-zinc-500">Quedan registrados fecha, hora, IP, navegador y la huella digital del documento. Te llega todo por correo.</p>
          </aside>
        </form>
      @endif
    @endif
  @endif

<script>
// Mostrar/ocultar bloques según una opción elegida: data-si="campo=valor1,valor2".
(function () {
  const bloques = document.querySelectorAll('[data-si]');
  function pintar() {
    bloques.forEach(b => {
      const [campo, vals] = b.dataset.si.split('=');
      const marcado = document.querySelector(`input[name="${campo}"]:checked`) || document.querySelector(`input[type=hidden][name="${campo}"]`);
      b.classList.toggle('hidden', !marcado || !vals.split(',').includes(marcado.value));
    });
  }
  document.addEventListener('change', pintar);
  pintar();
})();

// Contactos y proyectos: obligatorios salvo que marque «Omitir por ahora» o no contrate plan.
(function () {
  const omitir = document.querySelector('[data-omitir]'), cuerpo = document.querySelector('[data-anexos]');
  if (!omitir || !cuerpo) return;
  function pintar() {
    const seccion = omitir.closest('[data-si]');
    const activo = !omitir.checked && !(seccion && seccion.classList.contains('hidden'));
    cuerpo.classList.toggle('opacity-40', omitir.checked);
    cuerpo.querySelectorAll('input, select').forEach(i => { i.disabled = omitir.checked; });
    cuerpo.querySelectorAll('[data-obligatorio]').forEach(i => { i.required = activo; });
  }
  document.addEventListener('change', pintar);
  pintar();
})();

// Identificación: formato según el tipo y aviso mientras se escribe.
(function () {
  const tipo = document.getElementById('cli_id_tipo'), num = document.getElementById('cli_id_numero');
  if (!tipo || !num) return;
  const etiqueta = document.querySelector('[data-id-etiqueta]'), ayuda = document.querySelector('[data-id-ayuda]'), estado = document.querySelector('[data-id-estado]');
  const reglas = {
    ine: { re: /^[A-Z]{6}\d{8}[HMX]\d{3}$/, max: 18, etiqueta: 'Clave de elector', ph: 'Ej. ABCDEF01020304H500',
           ayuda: '18 caracteres: 6 letras, 8 números, H o M y 3 números. Viene en el frente de tu INE, junto a «CLAVE DE ELECTOR».' },
    pasaporte: { re: /^[A-Z0-9]{6,12}$/, max: 12, etiqueta: 'Número de pasaporte', ph: 'Ej. G12345678', ayuda: 'El número que viene en la hoja de datos de tu pasaporte.' },
  };
  function pintar() {
    const r = reglas[tipo.value];
    etiqueta.textContent = r.etiqueta; ayuda.textContent = r.ayuda; num.placeholder = r.ph; num.maxLength = r.max;
    num.value = num.value.toUpperCase().replace(/\s+/g, '');
    const v = num.value;
    const ok = r.re.test(v);
    num.setCustomValidity(v && !ok ? (tipo.value === 'ine' ? 'La clave de elector no tiene el formato correcto.' : 'El número de pasaporte no tiene el formato correcto.') : '');
    num.classList.toggle('!border-red-400', !!v && !ok);
    num.classList.toggle('!border-emerald-400', ok);
    estado.textContent = !v ? '' : ok ? '✓ Formato correcto' : (tipo.value === 'ine' ? `Llevas ${v.length} de 18 caracteres.` : 'Solo letras y números, de 6 a 12.');
    estado.className = 'mt-1 text-xs ' + (ok ? 'text-emerald-300' : 'text-amber-300');
  }
  tipo.addEventListener('change', pintar); num.addEventListener('input', pintar); pintar();
})();

// Firma con mouse, trackpad o dedo (la del cliente y, si hay, la del testigo).
function padDeFirma(canvas, estado, borrar, textos) {
  const ctx = canvas.getContext('2d');
  // «trazos» es la longitud total dibujada, en px: mide firma real, no clics sueltos.
  let trazos = 0, dibujando = false, ultimo = null, anchoPrevio = 0;
  function ajustar() {
    const r = canvas.getBoundingClientRect(), dpr = Math.max(window.devicePixelRatio || 1, 2);
    if (!r.width) return;
    anchoPrevio = r.width;
    canvas.width = r.width * dpr; canvas.height = r.height * dpr;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#1e2a78';
    trazos = 0; estado.textContent = textos.vacio; estado.className = 'text-xs text-zinc-500';
  }
  const punto = e => { const r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top, p: e.pressure || 0.5 }; };
  canvas.addEventListener('pointerdown', e => { if (!anchoPrevio) ajustar(); dibujando = true; ultimo = punto(e); canvas.setPointerCapture(e.pointerId); });
  canvas.addEventListener('pointermove', e => {
    if (!dibujando) return;
    const p = punto(e);
    ctx.lineWidth = 1.6 + p.p * 2.2;
    ctx.beginPath(); ctx.moveTo(ultimo.x, ultimo.y); ctx.lineTo(p.x, p.y); ctx.stroke();
    trazos += Math.hypot(p.x - ultimo.x, p.y - ultimo.y);
    ultimo = p;
  });
  const soltar = () => { if (dibujando && trazos) { estado.textContent = textos.listo; estado.className = 'text-xs text-zinc-500'; } dibujando = false; };
  canvas.addEventListener('pointerup', soltar); canvas.addEventListener('pointerleave', soltar);
  borrar.addEventListener('click', ajustar);
  // En celulares el navegador dispara «resize» al esconder su barra: solo se
  // reajusta (y se borra) si de verdad cambió el ancho del recuadro.
  window.addEventListener('resize', () => { const w = canvas.getBoundingClientRect().width; if (w && Math.abs(w - anchoPrevio) > 2) ajustar(); });
  ajustar();
  return {
    ajustar,
    completa: () => trazos >= 150,
    aviso: t => { estado.textContent = t; estado.className = 'text-xs text-red-300'; },
    // Se exporta a un tamaño fijo y con fondo transparente para ponerla sobre el PDF.
    png: () => { const out = document.createElement('canvas'); out.width = 900; out.height = Math.round(900 * canvas.height / canvas.width); out.getContext('2d').drawImage(canvas, 0, 0, out.width, out.height); return out.toDataURL('image/png'); },
  };
}

(function () {
  const form = document.getElementById('form-firma');
  if (!form) return;
  const metodo = document.getElementById('metodo');
  const firma = padDeFirma(document.getElementById('lienzo'), document.getElementById('lienzo-estado'), document.getElementById('borrar'),
    { vacio: 'Aún no has firmado.', listo: 'Firma lista. Si no te gustó, bórrala y repítela.' });

  // Testigo opcional: el recuadro se prepara al mostrarse (oculto no tiene medidas).
  const conTestigo = document.getElementById('con_testigo'), bloqueTestigo = document.getElementById('bloque-testigo');
  let testigo = null;
  function pintarTestigo() {
    if (!conTestigo) return;
    bloqueTestigo.classList.toggle('hidden', !conTestigo.checked);
    document.getElementById('testigo_nombre').required = conTestigo.checked && metodo.value === 'trazo';
    if (conTestigo.checked && !testigo) {
      testigo = padDeFirma(document.getElementById('lienzo-testigo'), document.getElementById('lienzo-testigo-estado'), document.getElementById('borrar-testigo'),
        { vacio: 'El testigo aún no firma.', listo: 'Firma del testigo lista.' });
    }
  }
  if (conTestigo) { conTestigo.addEventListener('change', pintarTestigo); pintarTestigo(); }

  function elegir(m) {
    metodo.value = m;
    document.querySelectorAll('[data-panel]').forEach(p => p.classList.toggle('hidden', p.dataset.panel !== m));
    document.querySelectorAll('[data-metodo]').forEach(b => b.className = 'rounded-control px-4 py-1.5 ' + (b.dataset.metodo === m ? 'bg-white text-black font-medium' : 'text-zinc-400'));
    pintarTestigo();
  }
  document.querySelectorAll('[data-metodo]').forEach(b => b.addEventListener('click', () => elegir(b.dataset.metodo)));
  elegir(metodo.value);

  form.addEventListener('submit', e => {
    if (metodo.value !== 'trazo') { if (conTestigo) conTestigo.checked = false; return; }
    if (!firma.completa()) { e.preventDefault(); firma.aviso('Dibuja tu firma completa antes de continuar.'); return; }
    document.getElementById('firma_png').value = firma.png();
    if (conTestigo && conTestigo.checked) {
      if (!testigo.completa()) { e.preventDefault(); testigo.aviso('Falta la firma completa del testigo.'); return; }
      document.getElementById('testigo_png').value = testigo.png();
    }
  });

  const pedir = document.getElementById('pedir-codigo'), msg = document.getElementById('codigo-msg');
  pedir.addEventListener('click', async () => {
    pedir.disabled = true; msg.textContent = 'Enviando…';
    try {
      const r = await fetch(@json(route('client.contracts.code', $contract)), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
      const j = await r.json();
      msg.textContent = j.message || 'Listo.'; msg.className = 'mt-2 text-xs ' + (r.ok ? 'text-emerald-300' : 'text-red-300');
    } catch (_) { msg.textContent = 'No se pudo enviar. Intenta de nuevo.'; msg.className = 'mt-2 text-xs text-red-300'; }
    setTimeout(() => { pedir.disabled = false; pedir.textContent = 'Reenviar código'; }, 45000);
  });
})();
</script>

@endsection
