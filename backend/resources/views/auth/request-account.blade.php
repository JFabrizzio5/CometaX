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
          @foreach ($intereses as $n => $i)
            <label class="opt"><input type="radio" name="interest" value="{{ $i }}" class="accent-violet-500" @checked(old('interest', $planElegido ? $intereses[0] : null) === $i) @if ($n === 0) data-es-plan @endif> {{ $i }}</label>
          @endforeach
        </div>
        @error('interest') <p class="mt-1 text-xs text-red-300">{{ $message }}</p> @enderror
      </div>

      {{-- Plan que quiere activar: se usa para preparar su contrato al aprobar la cuenta. --}}
      <div data-bloque-plan class="{{ old('interest', $planElegido ? $intereses[0] : null) === $intereses[0] ? '' : 'hidden' }} space-y-3 rounded-2xl border border-violet-400/30 bg-violet-500/[0.06] p-4">
        <span class="lbl">Plan que quieres activar</span>
        <div class="grid gap-2 sm:grid-cols-3">
          @foreach ($planes as $k => $p)
            <label class="opt flex-col !items-start"><span class="flex items-center gap-2"><input type="radio" name="plan" value="{{ $k }}" class="accent-violet-500" @checked(old('plan', $planElegido) === $k)> <b>{{ $p['nombre'] }}</b></span>
              <span class="text-xs text-zinc-400">${{ number_format($p['congelado']) }}/mes congelado · ${{ number_format($p['mesames']) }} mes a mes · IVA incl.</span></label>
          @endforeach
        </div>
        @error('plan') <p class="text-xs text-red-300">{{ $message }}</p> @enderror
        <div class="grid gap-2 sm:grid-cols-2">
          @foreach ($modalidades as $k => $t)
            <label class="opt"><input type="radio" name="modalidad" value="{{ $k }}" class="accent-violet-500" @checked(old('modalidad', 'congelado') === $k)> {{ $t }}</label>
          @endforeach
        </div>
        @error('modalidad') <p class="text-xs text-red-300">{{ $message }}</p> @enderror
        <p class="text-xs text-zinc-400">Al aprobar tu cuenta te preparamos el contrato con este plan. Antes de firmar es necesario leer y aceptar los Términos y condiciones vigentes del servicio; te llegan con el contrato.</p>
      </div>
      <div><label class="lbl">¿Qué necesitas?</label><textarea name="message" rows="4" class="inp" placeholder="En dos o tres líneas: tu sistema, tu problema o tu idea." required>{{ old('message') }}</textarea></div>
      <label class="flex items-start gap-3 text-xs text-zinc-400"><input type="checkbox" name="privacy" value="1" class="mt-0.5 accent-violet-500" @checked(old('privacy'))>
        <span>Leí el <a href="{{ route('privacy') }}" target="_blank" class="text-white underline">aviso de privacidad</a> y autorizo a CometaX a usar estos datos para responder mi solicitud y, si se aprueba, abrir mi cuenta. Acepto que las comunicaciones formales sean por correo.</span></label>
      <button class="btn-pri h-12 w-full">Enviar solicitud</button>
    </form>
    <script>
      (function () {
        const bloque = document.querySelector('[data-bloque-plan]');
        const pintar = () => {
          const esPlan = !!document.querySelector('[data-es-plan]:checked');
          bloque.classList.toggle('hidden', !esPlan);
          bloque.querySelectorAll('input[name=plan]').forEach(i => i.required = esPlan);
        };
        document.querySelectorAll('input[name=interest]').forEach(i => i.addEventListener('change', pintar));
        pintar();
      })();
    </script>
    <p class="mt-5 text-center text-sm text-zinc-400">¿Ya tienes cuenta? <a href="{{ route('login') }}" class="text-white underline underline-offset-4">Entra</a></p>
  @endif
@endcomponent
@endsection
