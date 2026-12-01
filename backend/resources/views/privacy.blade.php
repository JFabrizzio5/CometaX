@extends('layouts.app')

@section('title', 'Aviso de privacidad')

@php
    $buzon = config('cometax.buzon');
    $domicilio = config('cometax.contrato_defaults.p_domicilio');
@endphp

@section('content')
@component('partials.auth-shell', ['ancho' => 'max-w-3xl'])
  <p class="kicker">Aviso de privacidad integral · versión {{ config('cometax.aviso_privacidad.version') }} · {{ config('cometax.aviso_privacidad.fecha') }}</p>
  <h1 class="mt-2 text-2xl font-semibold tracking-tight">Aviso de privacidad</h1>

  <div class="mt-6 space-y-5 text-sm leading-relaxed text-zinc-300 [&_h2]:mt-6 [&_h2]:text-base [&_h2]:font-semibold [&_h2]:text-white [&_li]:ml-5 [&_li]:list-disc">
    <section>
      <h2>1. Quién es responsable de tus datos</h2>
      <p>{{ implode(' y ', config('cometax.prestadores')) }}, personas físicas que prestan servicios bajo el nombre comercial «CometaX» (cometax.click), son responsables del tratamiento de tus datos personales.
        @if ($domicilio) Domicilio: {{ $domicilio }}. @endif
        Para cualquier asunto de privacidad: <b class="text-white">{{ $buzon }}</b>.</p>
    </section>

    <section>
      <h2>2. Qué datos tratamos</h2>
      <ul>
        <li><b>Identificación y contacto:</b> nombre, empresa, cargo, correo, teléfono o WhatsApp.</li>
        <li><b>Para el contrato:</b> razón social, RFC, domicilio, datos del acta constitutiva o poder, tipo de identificación y su clave (por ejemplo, la clave de elector), datos de facturación y de las personas de contacto que tú nos indiques.</li>
        <li><b>Evidencia de la firma:</b> imagen de la firma que trazas o el PDF que subes, fecha y hora, dirección IP, navegador, tiempo de lectura de los documentos y la confirmación del código enviado a tu correo.</li>
        <li><b>Copia de tu identificación oficial:</b> nos llega por correo y no se guarda en el portal.</li>
      </ul>
      <p>No te pedimos datos sensibles. Si tus sistemas los manejan, su tratamiento se rige por la cláusula de protección de datos del contrato, donde actuamos como encargados.</p>
    </section>

    <section>
      <h2>3. Para qué los usamos</h2>
      <p><b>Finalidades necesarias</b> (sin ellas no podemos darte el servicio):</p>
      <ul>
        <li>Revisar tu solicitud y, si se aprueba, crear tu cuenta del portal.</li>
        <li>Preparar, firmar, conservar y verificar contratos, fichas y órdenes de servicio.</li>
        <li>Prestar los servicios contratados, atender incidencias y peticiones y comunicarnos contigo.</li>
        <li>Facturar y cobrar, y cumplir obligaciones legales y fiscales.</li>
        <li>Conservar la evidencia de los acuerdos y defender nuestros derechos o los tuyos.</li>
      </ul>
      <p><b>Finalidad opcional:</b> mencionarte como cliente o mostrar el trabajo en nuestro portafolio, solo si lo autorizas expresamente en el contrato. Puedes negarte o retirarlo en cualquier momento escribiendo a {{ $buzon }}.</p>
    </section>

    <section>
      <h2>4. Con quién los compartimos</h2>
      <p>No vendemos ni cedemos tus datos. Los compartimos solo con proveedores que nos ayudan a operar y que los tratan por nuestra cuenta: el hospedaje y el correo del portal y, si entras con tu cuenta de Google, Google para autenticarte. También los entregaríamos a autoridades cuando una ley o una orden lo exija. Estas comunicaciones no requieren tu consentimiento conforme a la ley.</p>
    </section>

    <section>
      <h2>5. Tus derechos (ARCO) y cómo revocar tu consentimiento</h2>
      <p>Puedes pedir <b>acceso</b> a tus datos, su <b>rectificación</b>, su <b>cancelación</b> u <b>oponerte</b> a su uso, y revocar tu consentimiento, escribiendo a <b class="text-white">{{ $buzon }}</b> desde el correo registrado con: tu nombre, qué derecho ejerces y sobre qué datos, y una copia de tu identificación (o la de tu representante y el documento que lo acredite). Te respondemos en un máximo de 20 días hábiles y, si procede, lo hacemos efectivo dentro de los 15 días hábiles siguientes.</p>
      <p>Algunos datos no pueden borrarse mientras sigan vigentes obligaciones del contrato o los plazos legales de conservación de documentos y comprobantes.</p>
    </section>

    <section>
      <h2>6. Cuánto tiempo los guardamos y cómo los protegemos</h2>
      <p>Los contratos firmados y su evidencia se conservan mientras dure la relación y durante los plazos que exigen las leyes mercantiles y fiscales. Los guardamos fuera de la parte pública del sitio, con acceso solo para el equipo de CometaX, y cada acceso del equipo a tu cuenta queda registrado.</p>
    </section>

    <section>
      <h2>7. Cookies</h2>
      <p>El portal usa solo cookies necesarias para mantener tu sesión y proteger los formularios. No usamos cookies de publicidad ni de rastreo.</p>
    </section>

    <section>
      <h2>8. Cambios a este aviso</h2>
      <p>Si este aviso cambia, publicaremos la nueva versión en esta página y te avisaremos por correo cuando el cambio sea relevante.</p>
    </section>
  </div>

  <p class="mt-8 text-center text-sm"><a href="{{ route('login') }}" class="text-white underline underline-offset-4">Ir al portal</a></p>
@endcomponent
@endsection
