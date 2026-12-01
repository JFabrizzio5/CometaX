{{-- Marco de las pantallas públicas: logo arriba y una tarjeta centrada. --}}
<div class="min-h-screen flex flex-col items-center justify-center px-5 py-14">
  <a href="{{ route('login') }}" class="flex items-center gap-3 mb-10">
    <span class="text-white">@include('partials.logo', ['class' => 'h-10 w-auto'])</span>
    <div>
      <p class="text-sm font-semibold tracking-tight">{{ config('app.name') }}</p>
      <p class="font-mono text-[11px] uppercase tracking-widest text-zinc-500">Portal de clientes</p>
    </div>
  </a>
  <div class="w-full {{ $ancho ?? 'max-w-md' }} rounded-card border border-white/10 bg-white/[0.03] p-7 sm:p-8">
    @if (session('status'))
      <div class="mb-5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
      <div class="mb-5 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200"><ul class="list-disc pl-4 space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    {{ $slot }}
  </div>
</div>
