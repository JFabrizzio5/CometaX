{{-- Formulario de alta de contrato, ficha u orden. Se reusa desde una petición de proyecto. --}}
@php
    $prefill = $prefill ?? [];
    $o = fn ($k, $def = '') => old("data.$k", $prefill[$k] ?? $def);
    $planes = config('cometax.planes');
    $defaults = config('cometax.contrato_defaults');
@endphp
<form method="POST" action="{{ route('admin.contracts.store') }}" class="mt-6 space-y-6">
  @csrf
  <input type="hidden" name="kind" value="{{ $kind }}">
  @if ($requestId)<input type="hidden" name="project_request_id" value="{{ $requestId }}">@endif

  <section class="card grid gap-4 sm:grid-cols-2">
    @if ($requestId)
      <input type="hidden" name="client_id" value="{{ $clientId }}">
    @else
      <div><label class="lbl">Cliente</label>
        <select name="client_id" class="inp" required><option value="">Elige…</option>@foreach (\App\Models\Client::orderBy('name')->get() as $c)<option value="{{ $c->id }}" @selected(old('client_id', $clientId) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    @endif
    <div><label class="lbl">Título (opcional)</label><input name="title" value="{{ old('title', $title ?? '') }}" class="inp" placeholder="Se arma solo si lo dejas vacío"></div>
    @if ($kind !== 'contrato')
      <div><label class="lbl">Proyecto existente (opcional)</label>
        <select name="project_id" class="inp"><option value="">—</option>@foreach (\App\Models\Project::orderBy('name')->get(['id', 'name']) as $p)<option value="{{ $p->id }}" @selected(old('project_id', $projectId ?? null) == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
    @endif
  </section>

  @if ($kind === 'contrato')
    <section class="card space-y-4">
      <div><h2 class="text-lg font-semibold">Datos de LOS PRESTADORES</h2><p class="hint">Ya vienen llenos. En el contrato solo va el RFC de cada uno; régimen fiscal e identificación se dejan en blanco (las copias de identificación son el Anexo H).</p></div>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="lbl">RFC de Joseph Fabrizzio</label><input name="data[p1_rfc]" value="{{ $o('p1_rfc', $defaults['p1_rfc']) }}" class="inp uppercase" maxlength="13"></div>
        <div><label class="lbl">RFC de José Ángel</label><input name="data[p2_rfc]" value="{{ $o('p2_rfc', $defaults['p2_rfc']) }}" class="inp uppercase" maxlength="13"></div>
        <div><label class="lbl">Ciudad de firma</label><input name="data[ciudad_firma]" value="{{ $o('ciudad_firma', $defaults['ciudad_firma']) }}" class="inp"></div>
        <div><label class="lbl">Domicilio para notificaciones (opcional)</label><input name="data[p_domicilio]" value="{{ $o('p_domicilio', $defaults['p_domicilio']) }}" class="inp" placeholder="Si se deja vacío, las notificaciones son por correo"></div>
      </div>
    </section>

    <section class="card space-y-4">
      <div><h2 class="text-lg font-semibold">Lo pactado (bloque C)</h2><p class="hint">Lo que llenes aquí le aparece fijo al cliente. Lo que dejes vacío lo elige él y la mensualidad sale del catálogo.</p></div>
      <div class="grid gap-3 sm:grid-cols-4">
        <div><label class="lbl">Contrata</label><select name="data[contrata]" class="inp"><option value="">Que elija</option>@foreach (['plan' => 'Plan', 'extra' => 'Servicio extra', 'ambos' => 'Ambos'] as $v => $t)<option value="{{ $v }}" @selected($o('contrata') === $v)>{{ $t }}</option>@endforeach</select></div>
        <div><label class="lbl">Plan</label><select name="data[plan]" class="inp"><option value="">Que elija</option>@foreach ($planes as $v => $p)<option value="{{ $v }}" @selected($o('plan') === $v)>{{ $p['nombre'] }}</option>@endforeach</select></div>
        <div><label class="lbl">Modalidad</label><select name="data[modalidad]" class="inp"><option value="">Que elija</option><option value="congelado" @selected($o('modalidad') === 'congelado')>Congelado 6 meses</option><option value="mesames" @selected($o('modalidad') === 'mesames')>Mes a mes</option></select></div>
        <div><label class="lbl">Pago</label><select name="data[pago]" class="inp"><option value="">Que elija</option><option value="prepago" @selected($o('pago') === 'prepago')>Por adelantado</option><option value="30" @selected((string) $o('pago') === '30')>A 30 días</option></select></div>
        <div><label class="lbl">Inicio</label><input type="date" name="data[plan_inicio]" value="{{ $o('plan_inicio') }}" class="inp"></div>
        <div><label class="lbl">Día de pago</label><input type="number" min="1" max="28" name="data[plan_dia_pago]" value="{{ $o('plan_dia_pago') }}" class="inp"></div>
        <div><label class="lbl">Moneda</label><select name="data[moneda]" class="inp" data-moneda><option value="MXN" @selected($o('moneda', 'MXN') === 'MXN')>Pesos (MXN)</option><option value="USD" @selected($o('moneda') === 'USD')>Dólares (USD)</option></select>
          <p class="hint hidden" data-solo-usd>En dólares: pon la mensualidad pactada (el catálogo es en pesos). Se agrega solo al Anexo F que el cliente puede pagar el equivalente en pesos al tipo de cambio FIX de Banxico.</p></div>
        <div><label class="lbl">Mensualidad pactada (con IVA)</label><input type="number" step="0.01" name="data[plan_mensualidad]" value="{{ $o('plan_mensualidad') }}" class="inp" placeholder="Catálogo"></div>
        <div><label class="lbl">Plazo forzoso hasta</label><input type="date" name="data[plan_hasta]" value="{{ $o('plan_hasta') }}" class="inp"></div>
        <div class="sm:col-span-2"><label class="lbl">Diagnóstico acreditable</label><input name="data[plan_diagnostico]" value="{{ $o('plan_diagnostico') }}" class="inp"></div>
        <div><label class="lbl">Servicio extra</label><input name="data[extra_servicio]" value="{{ $o('extra_servicio') }}" class="inp"></div>
        <div><label class="lbl">Precio extra (sin IVA)</label><input type="number" step="0.01" name="data[extra_precio]" value="{{ $o('extra_precio') }}" class="inp"></div>
      </div>
    </section>

    <section class="card space-y-4">
      <h2 class="text-lg font-semibold">Pago y factura (bloque D)</h2>
      <div class="grid gap-3 sm:grid-cols-3">
        @php
          $cuentas = collect(config('cometax.cuentas'))->map(fn ($c, $k) => ['clabe' => $c['clabe'], 'banco' => $c['clabe'] ? $c['banco'].' · '.config('cometax.prestadores.'.$k) : ''])->all();
        @endphp
        <div><label class="lbl">Recibe los pagos y factura</label>
          <select name="data[cobra]" class="inp" required data-cobra>
            @foreach (config('cometax.prestadores') as $v => $n)<option value="{{ $v }}" @selected($o('cobra') === $v)>{{ $n }}</option>@endforeach
            <option value="ambos" @selected($o('cobra') === 'ambos')>Ambos (dividido o a cualquiera de las dos cuentas)</option>
          </select></div>
        <div><label class="lbl">Método</label><select name="data[metodo]" class="inp" required data-metodo><option value="transferencia" @selected($o('metodo') === 'transferencia')>Transferencia</option><option value="efectivo" @selected($o('metodo') === 'efectivo')>Efectivo contra recibo</option><option value="otro" @selected($o('metodo') === 'otro')>Otro</option></select></div>
        <div data-una-cuenta><label class="lbl">CLABE</label><input name="data[pago_clabe]" value="{{ $o('pago_clabe') }}" class="inp font-mono" maxlength="18" inputmode="numeric" placeholder="Vacía = se notifica por correo" data-clabe></div>
        <div data-una-cuenta><label class="lbl">Banco y titular</label><input name="data[pago_banco]" value="{{ $o('pago_banco') }}" class="inp" data-banco></div>
        <div data-ambos class="hidden sm:col-span-2 rounded-xl border border-white/10 bg-white/[0.02] p-3 text-sm">
          <p class="lbl">Cuentas · factura quien recibe cada pago</p>
          @foreach (config('cometax.prestadores') as $k => $n)
            <p class="mt-1 text-zinc-300">{{ $n }} · <span class="font-mono">{{ $cuentas[$k]['clabe'] ?: 'sin CLABE configurada' }}</span> {{ $cuentas[$k]['clabe'] ? '· '.config('cometax.cuentas.'.$k.'.banco') : '' }}</p>
          @endforeach
        </div>
        <div data-ambos class="hidden"><label class="lbl">Cómo se reparte cada pago</label><input name="data[reparto]" value="{{ $o('reparto', '50 % a cada uno') }}" class="inp" maxlength="60" list="repartos">
          <datalist id="repartos"><option value="50 % a cada uno"><option value="100 % a cualquiera de las dos cuentas"><option value="60 % Joseph y 40 % José Ángel"></datalist>
          <p class="hint">Ej. «100 % a cualquiera de las dos cuentas». La factura la emite quien reciba el pago.</p></div>
        <p class="sm:col-span-3 text-xs text-zinc-500">
          La CLABE se llena sola con la cuenta de quien cobra. Cámbiala solo si este cliente paga a una cuenta distinta; si la borras, el contrato dirá que se notifica por correo. El contrato aclara que los cambios de cuenta solo valen por correo de {{ config('cometax.buzon') }}.
        </p>
        <script>
        (function () {
          const m = document.querySelector('[data-moneda]');
          if (m) { const t = () => document.querySelectorAll('[data-solo-usd]').forEach(e => e.classList.toggle('hidden', m.value !== 'USD')); m.addEventListener('change', t); t(); }
        })();
        (function () {
          const cuentas = @json($cuentas);
          const cobra = document.querySelector('[data-cobra]'), clabe = document.querySelector('[data-clabe]'), banco = document.querySelector('[data-banco]');
          let previa = cuentas[cobra.value] || null;
          function pintar(inicio) {
            const ambos = cobra.value === 'ambos';
            document.querySelectorAll('[data-ambos]').forEach(e => e.classList.toggle('hidden', !ambos));
            document.querySelectorAll('[data-una-cuenta]').forEach(e => e.classList.toggle('hidden', ambos));
            if (ambos) { clabe.value = ''; banco.value = ''; previa = null; return; }
            const c = cuentas[cobra.value];
            // Solo reemplaza si estaba vacía o tenía la cuenta del otro prestador (no pisa una cuenta escrita a mano).
            if (c && c.clabe && (inicio ? !clabe.value : (!clabe.value || (previa && clabe.value === previa.clabe)))) {
              clabe.value = c.clabe; banco.value = c.banco;
            }
            previa = c;
          }
          cobra.addEventListener('change', () => pintar(false));
          pintar(true);
        })();
        </script>
        <div><label class="lbl">Otro método (cuál)</label><input name="data[pago_otro]" value="{{ $o('pago_otro') }}" class="inp" placeholder="Ej. cripto: USDT red Tron; wallet por correo">
          <p class="hint">Cripto, PayPal, tarjeta… Si es cripto pon moneda y red; la wallet se manda por correo como la CLABE.</p></div>
        <div><label class="lbl">Condiciones particulares</label><select name="data[anexo_f]" class="inp"><option value="no">No aplica</option><option value="si" @selected($o('anexo_f') === 'si')>Sí, Anexo F</option></select></div>
        <div class="sm:col-span-3"><label class="lbl">Anexo F · condiciones particulares</label><textarea name="data[condiciones_particulares]" rows="3" class="inp">{{ $o('condiciones_particulares') }}</textarea></div>
      </div>
    </section>
  @else
    <section class="card space-y-4">
      <h2 class="text-lg font-semibold">{{ $kind === 'orden_servicio' ? 'Orden de servicio (servicio extra, sin IVA)' : 'Ficha de proyecto (en cupo del plan)' }}</h2>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="lbl">Proyecto o módulo</label><input name="data[proyecto]" value="{{ $o('proyecto') }}" class="inp" required></div>
        <div><label class="lbl">Contrato al que pertenece (folio)</label><input name="data[contrato_folio]" value="{{ $o('contrato_folio') }}" class="inp" placeholder="CTX-2026-0001"></div>
        <div class="sm:col-span-2"><label class="lbl">Objetivo</label><textarea name="data[objetivo]" rows="2" class="inp" required>{{ $o('objetivo') }}</textarea></div>
        <div><label class="lbl">Entregables</label><textarea name="data[entregables]" rows="4" class="inp" required>{{ $o('entregables') }}</textarea></div>
        <div><label class="lbl">Lo que queda fuera</label><textarea name="data[fuera_alcance]" rows="4" class="inp" required>{{ $o('fuera_alcance') }}</textarea></div>
        <div><label class="lbl">Tamaño</label><select name="data[tamano]" class="inp">@foreach (['chico', 'mediano', 'grande', 'no aplica'] as $t)<option value="{{ $t }}" @selected($o('tamano') === $t)>{{ ucfirst($t) }}</option>@endforeach</select></div>
        <div><label class="lbl">Etapas y fechas</label><textarea name="data[etapas]" rows="2" class="inp">{{ $o('etapas') }}</textarea></div>
        <div><label class="lbl">Inicio</label><input name="data[fecha_inicio]" value="{{ $o('fecha_inicio') }}" class="inp"></div>
        <div><label class="lbl">Entrega estimada</label><input name="data[fecha_entrega]" value="{{ $o('fecha_entrega') }}" class="inp"></div>
        <div class="sm:col-span-2"><label class="lbl">Criterios de aceptación</label><textarea name="data[criterios]" rows="3" class="inp" required>{{ $o('criterios') }}</textarea></div>
        @if ($kind === 'orden_servicio')
          <div><label class="lbl">Precio (sin IVA)</label><input name="data[precio]" value="{{ $o('precio') }}" class="inp" required placeholder="$28,500 MXN más IVA"></div>
          <div><label class="lbl">Anticipo</label><input name="data[anticipo]" value="{{ $o('anticipo') }}" class="inp" placeholder="50 % al firmar"></div>
        @endif
        <div class="sm:col-span-2"><label class="lbl">Notas</label><textarea name="data[notas]" rows="2" class="inp">{{ $o('notas') }}</textarea></div>
      </div>
    </section>
  @endif

  <section class="card space-y-4">
    <div><label class="lbl">Mensaje para el cliente en el correo (opcional)</label><textarea name="data[_mensaje]" rows="2" class="inp">{{ old('data._mensaje') }}</textarea></div>
    <label class="flex items-center gap-3 text-sm text-zinc-300"><input type="checkbox" name="enviar" value="1" class="accent-violet-500" checked> Enviarlo al cliente en cuanto se guarde (le llega el correo con instrucciones)</label>
    <div class="flex justify-end"><button class="btn-violet">Guardar</button></div>
  </section>
</form>
