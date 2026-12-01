<!DOCTYPE html>
<html lang="es" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="csrf-token" content="{{ csrf_token() }}" />
<title>@yield('title', 'Portal') · {{ config('app.name') }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet" />
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: {
      extend: {
        fontFamily: {
          sans: ['Inter', 'ui-sans-serif', 'sans-serif'],
          mono: ['JetBrains Mono', 'ui-monospace', 'monospace'],
        },
        borderRadius: { card: '24px', control: '23px' },
      },
    },
  };
</script>
<style type="text/tailwindcss">
  /* Piezas compartidas del portal y del panel (contratación, mensajes, términos). */
  .card { @apply rounded-card border border-white/10 bg-white/[0.03] p-6; }
  .lbl { @apply block font-mono text-[10px] uppercase tracking-widest text-zinc-400; }
  .hint { @apply mt-1 text-xs text-zinc-500; }
  .inp { @apply mt-2 w-full rounded-xl bg-white/5 border border-white/15 px-4 py-2.5 text-sm text-white outline-none transition placeholder:text-zinc-600 focus:border-violet-400/70 focus:bg-white/[0.07] disabled:opacity-60; }
  select.inp option { @apply bg-zinc-900; }
  .btn { @apply inline-flex h-11 items-center justify-center gap-2 rounded-control border border-white/15 px-5 text-sm font-medium text-zinc-200 transition hover:border-white/35 hover:text-white disabled:opacity-50; }
  .btn-pri { @apply inline-flex h-11 items-center justify-center gap-2 rounded-control bg-white px-5 text-sm font-semibold text-black transition hover:bg-zinc-200 disabled:opacity-50; }
  .btn-violet { @apply inline-flex h-11 items-center justify-center gap-2 rounded-control bg-violet-600 px-5 text-sm font-semibold text-white transition hover:bg-violet-500 disabled:opacity-50; }
  .chip { @apply inline-flex items-center rounded-full border px-2.5 py-1 font-mono text-[10px] uppercase tracking-widest; }
  .kicker { @apply font-mono text-[11px] uppercase tracking-widest text-zinc-500; }
  .opt { @apply flex cursor-pointer items-center gap-2 rounded-xl border border-white/10 bg-white/[0.02] px-3 py-2.5 text-sm text-zinc-300 transition hover:border-white/25 has-[:checked]:border-violet-400/70 has-[:checked]:bg-violet-500/10 has-[:checked]:text-white; }
</style>
<style>
  body { background: #050505; }
  .bg-grid {
    background-image: linear-gradient(to right, rgba(255,255,255,0.045) 1px, transparent 1px),
      linear-gradient(to bottom, rgba(255,255,255,0.045) 1px, transparent 1px);
    background-size: 44px 44px;
  }
  .glow { filter: blur(110px); }
</style>
</head>
<body class="font-sans text-white antialiased min-h-screen relative">

  <div class="fixed inset-0 bg-grid opacity-40 [mask-image:radial-gradient(ellipse_80%_60%_at_50%_0%,black,transparent)] pointer-events-none"></div>
  <div class="glow fixed -top-40 -left-40 h-96 w-96 rounded-full bg-white/10 pointer-events-none"></div>

  @if (session('impersonator_consultant_id'))
    <div class="relative z-30 flex flex-wrap items-center justify-center gap-x-4 gap-y-2 bg-amber-500 px-4 py-2 text-center text-sm font-medium text-black">
      <span>Estás viendo el portal como cliente{{ auth('web')->user()?->client ? ' — '.auth('web')->user()->client->name : '' }}.</span>
      <form method="POST" action="{{ route('impersonation.stop') }}">
        @csrf
        <button class="rounded-full bg-black/85 px-3 py-1 font-mono text-[11px] uppercase tracking-widest text-white transition hover:bg-black">
          Salir de la vista · Volver al panel
        </button>
      </form>
    </div>
  @endif

  <div class="relative">
    @yield('content')
  </div>

  @if ($errors->any())
  <script>
  // Errores del servidor marcados en su propio campo: borde rojo, mensaje debajo
  // y la página baja al primero. La lista de arriba solo resume.
  document.addEventListener('DOMContentLoaded', function () {
    const errores = @json($errors->messages());
    let primero = null;
    const buscar = function (llave) {
      const p = llave.split('.');
      const nombres = [p[0] + p.slice(1).map(function (x) { return '[' + x + ']'; }).join(''), p[0] + '[]', p[0]];
      for (const n of nombres) { const el = document.querySelector('[name="' + n + '"]'); if (el) return el; }
      return null;
    };
    Object.keys(errores).forEach(function (llave) {
      const el = buscar(llave);
      if (!el || el.type === 'hidden') return;
      const grupo = (el.type === 'radio' || el.type === 'checkbox') ? (el.closest('.grid') || el.closest('label') || el.parentElement) : el;
      grupo.style.outline = '2px solid #f87171'; grupo.style.outlineOffset = '3px'; grupo.style.borderRadius = grupo.style.borderRadius || '12px';
      const msg = document.createElement('p');
      msg.textContent = errores[llave][0];
      msg.style.cssText = 'color:#fca5a5;font-size:12px;margin-top:6px;';
      msg.setAttribute('data-error-campo', '');
      grupo.insertAdjacentElement('afterend', msg);
      const limpiar = function () { grupo.style.outline = ''; msg.remove(); };
      (grupo.matches('input,select,textarea') ? [grupo] : grupo.querySelectorAll('input,select,textarea')).forEach(function (c) {
        c.addEventListener('input', limpiar, { once: true }); c.addEventListener('change', limpiar, { once: true });
      });
      if (!primero) primero = el;
    });
    if (primero) {
      const details = primero.closest('details'); if (details) details.open = true;
      setTimeout(function () {
        primero.scrollIntoView({ block: 'center', behavior: 'instant' });
        if (primero.type !== 'radio' && primero.type !== 'checkbox') primero.focus({ preventScroll: true });
      }, 50);
    }
  });
  </script>
  @endif

  <script>
  // Un formulario se envía una sola vez: al primer envío se desactivan sus botones.
  // Evita el doble clic que repetía acciones (y daba 403 al aprobar una solicitud).
  document.addEventListener('submit', function (e) {
    const f = e.target;
    if (e.defaultPrevented || (f.method || '').toLowerCase() !== 'post' || f.dataset.enviando) return;
    f.dataset.enviando = '1';
    f.querySelectorAll('button:not([type=button]), input[type=submit]').forEach(function (b) {
      b.disabled = true;
      if (b.tagName === 'BUTTON') { b.dataset.texto = b.innerHTML; b.innerHTML = 'Procesando…'; }
    });
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-enviando]').forEach(function (f) {
      delete f.dataset.enviando;
      f.querySelectorAll('button[disabled]').forEach(function (b) { b.disabled = false; if (b.dataset.texto) b.innerHTML = b.dataset.texto; });
    });
  });
  </script>

</body>
</html>
