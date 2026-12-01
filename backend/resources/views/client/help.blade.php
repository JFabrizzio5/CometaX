@extends('layouts.client')

@section('title', 'Cómo trabajamos')

@php $wa = config('cometax.whatsapp'); @endphp

@section('client-content')

  <p class="kicker">Cómo trabajamos</p>
  <h1 class="mt-2 text-3xl font-semibold tracking-tight">Todo lo que necesitas saber, en una página</h1>

  <div class="mt-8 grid gap-4 md:grid-cols-2">
    <section class="card">
      <h2 class="text-lg font-semibold">Lo formal va por correo</h2>
      <p class="mt-2 text-sm text-zinc-400">Contratos, cambios, pagos, cancelaciones y aprobaciones se hacen por correo a <b class="text-white">{{ config('cometax.buzon') }}</b>. El portal te ayuda: cuando firmas o mandas algo aquí, el correo se envía solo y te llega tu copia.</p>
    </section>
    <section class="card">
      <h2 class="text-lg font-semibold">Horario</h2>
      <p class="mt-2 text-sm text-zinc-400">Atendemos {{ config('cometax.horario') }}. Fuera de horario, según disponibilidad. WhatsApp es <b class="text-zinc-200">solo para mensajes</b> (sin llamadas):</p>
      <ul class="mt-2 text-sm text-zinc-300">@foreach ($wa as $w)<li>{{ $w['nombre'] }} · {{ $w['numero'] }}</li>@endforeach</ul>
    </section>
  </div>

  <h2 class="mt-10 kicker">¿Qué hago si…?</h2>
  <div class="mt-4 grid gap-4 md:grid-cols-3">
    <a href="{{ route('client.incidents') }}" class="card transition hover:border-violet-400/40">
      <p class="font-medium">…algo no funciona?</p>
      <p class="mt-2 text-sm text-zinc-400">Repórtalo en «Reportar un problema»: qué pasó, en qué sistema y una captura. Te avisamos cuando cambie de estado.</p>
    </a>
    <a href="{{ route('client.requests.create') }}" class="card transition hover:border-violet-400/40">
      <p class="font-medium">…quiero algo nuevo o un cambio?</p>
      <p class="mt-2 text-sm text-zinc-400">Haz una petición. Te mandamos la ficha (o la orden de servicio con precio) y empezamos cuando la firmas.</p>
    </a>
    <a href="{{ route('client.contracts') }}" class="card transition hover:border-violet-400/40">
      <p class="font-medium">…me toca firmar algo?</p>
      <p class="mt-2 text-sm text-zinc-400">Aparece arriba en morado. Llenas tus datos, revisas el PDF y firmas con el mouse o el trackpad, o subes el PDF firmado.</p>
    </a>
  </div>

  <h2 class="mt-10 kicker">Lo importante del contrato</h2>
  <div class="mt-4 card">
    <ul class="space-y-3 text-sm text-zinc-300">
      <li><b>Pagos:</b> la mensualidad se paga cada mes, por adelantado o a 30 días, solo a la persona y por el medio que dice tu contrato. Un cambio de cuenta solo vale si te lo pedimos los dos prestadores por correo.</li>
      <li><b>Qué incluye tu plan:</b> mantenimiento de los sistemas registrados y proyectos dentro de tu cupo. No incluye soporte a usuarios, capacitación ni operación diaria (se cotizan aparte).</li>
      <li><b>Cancelar:</b> por WhatsApp <b>y</b> por correo, al menos 2 semanas antes del siguiente mes. Te confirmamos por correo y coordinamos la entrega.</li>
      <li><b>Cambios de precio o de términos:</b> te avisamos con 2 semanas. Con precio congelado necesitan tu «Acepto»; mes a mes aplican si no cancelas.</li>
    </ul>
    <a href="{{ route('client.terms') }}" class="btn mt-5">Términos y condiciones vigentes</a>
  </div>

  <h2 class="mt-10 kicker">¿Cómo sé que un documento es auténtico?</h2>
  <div class="mt-4 card text-sm text-zinc-300">
    Cada hoja de lo que firmas lleva tu rúbrica al margen, el folio, «hoja X de N», un código y un QR. Además el PDF va sellado digitalmente por CometaX. En <a class="text-violet-300 underline" href="{{ route('verify.show') }}">la página de verificación</a> cualquiera puede subir el PDF o escribir el código de una hoja y comprobar que no cambió.
  </div>

@endsection
