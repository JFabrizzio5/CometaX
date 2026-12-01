@extends('layouts.app')

@section('title', 'Solicitar cuenta')

@section('content')
@component('partials.auth-shell', ['ancho' => 'max-w-xl'])
  @if (session('enviada'))
    <h1 class="text-2xl font-semibold tracking-tight">¡Listo! Recibimos tu solicitud</h1>
    <p class="mt-3 text-sm text-zinc-400">Te enviamos una confirmación por correo. La revisamos a mano y te contestamos en máximo <b class="text-white">2 días hábiles</b>. Si la aprobamos, te llega un enlace para crear tu contraseña.</p>
    <ol class="mt-6 space-y-2 text-sm text-zinc-300">
      <li><span class="font-mono text-violet-300">1</span> Aprobamos tu cuenta y creas tu contraseña.</li>
      <li><span class="font-mono text-violet-300">2</span> Te enviamos tu contrato; llenas tus datos en el portal.</li>
      <li><span class="font-mono text-violet-300">3</span> Lees los términos y firmas con el mouse o el trackpad (o subes el PDF firmado).</li>
      <li><span class="font-mono text-violet-300">4</span> Nos mandas copia de tu INE por correo con el folio del contrato.</li>
      <li><span class="font-mono text-violet-300">5</span> Lo aceptamos, te mandamos las INE de los prestadores y te llega el ejemplar final.</li>
    </ol>
    <a href="{{ route('login') }}" class="btn mt-6 w-full">Volver al inicio</a>
  @else
    <h1 class="text-2xl font-semibold tracking-tight">Solicita tu cuenta</h1>
    <p class="mt-2 text-sm text-zinc-400">Las cuentas las aprobamos a mano. Cuéntanos quién eres y qué necesitas; te contestamos por correo.</p>

    <form method="POST" action="{{ route('account-request.store') }}" class="mt-7 space-y-4">
      @csrf
      <div class="hidden" aria-hidden="true"><input name="sitio_web" tabindex="-1" autocomplete="off"></div>
      <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="lbl">Tu nombre</label><input name="name" value="{{ old('name') }}" class="inp" required autofocus></div>
        <div><label class="lbl">Empresa (opcional)</label><input name="company" value="{{ old('company') }}" class="inp"></div>
        <div><label class="lbl">Correo</label><input type="email" name="email" value="{{ old('email') }}" class="inp" required></div>
        <div><label class="lbl">WhatsApp (opcional)</label><input name="phone" value="{{ old('phone') }}" class="inp"></div>
      </div>
      <div>
        <span class="lbl">¿Qué te interesa?</span>
        <div class="mt-2 grid gap-2">
          @foreach ($intereses as $i)
            <label class="opt"><input type="radio" name="interest" value="{{ $i }}" class="accent-violet-500" @checked(old('interest') === $i)> {{ $i }}</label>
          @endforeach
        </div>
      </div>
      <div><label class="lbl">¿Qué necesitas?</label><textarea name="message" rows="4" class="inp" placeholder="En dos o tres líneas: tu sistema, tu problema o tu idea." required>{{ old('message') }}</textarea></div>
      <label class="flex items-start gap-3 text-xs text-zinc-400"><input type="checkbox" name="privacy" value="1" class="mt-0.5 accent-violet-500" @checked(old('privacy'))>
        <span>Leí el <a href="{{ route('privacy') }}" target="_blank" class="text-white underline">aviso de privacidad</a> y autorizo a CometaX a usar estos datos para responder mi solicitud y, si se aprueba, abrir mi cuenta. Acepto que las comunicaciones formales sean por correo.</span></label>
      <button class="btn-pri h-12 w-full">Enviar solicitud</button>
    </form>
    <p class="mt-5 text-center text-sm text-zinc-400">¿Ya tienes cuenta? <a href="{{ route('login') }}" class="text-white underline underline-offset-4">Entra</a></p>
  @endif
@endcomponent
@endsection
