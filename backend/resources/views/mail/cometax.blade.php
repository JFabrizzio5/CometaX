@component('mail::message')
# {{ $titulo }}

{{-- Todo se escapa: el Markdown lo arma Correos y los textos de terceros llegan neutralizados. --}}
@foreach ($lineas as $linea)
{{ $linea }}

@endforeach
@if ($boton)
@component('mail::button', ['url' => $boton[1]])
{{ $boton[0] }}
@endcomponent
@endif

@foreach ($pie as $p)
{{ $p }}

@endforeach
---

<small>Este correo forma parte del registro formal entre las partes. Todo lo relativo a tu contrato se atiende por correo en **{{ config('cometax.buzon') }}** ({{ config('cometax.horario') }}). Los números de WhatsApp son solo para mensajes. [Aviso de privacidad]({{ route('privacy') }}).</small>
@endcomponent
