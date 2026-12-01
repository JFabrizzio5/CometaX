{{--
  Layout del portal de cliente. Las vistas hacen @extends('layouts.client') y
  llenan @section('client-content'). Arriba de todo avisa lo que el cliente
  tiene pendiente (firmar, aceptar términos, mensajes) para que no se pierda.
--}}
@extends('layouts.app')

@php
    $u = auth('web')->user();
    $cli = $u?->client;
    $porFirmar = $cli ? $cli->contracts()->whereIn('status', ['enviado', 'rechazado'])->count() : 0;
    $sinLeer = $cli ? $cli->messages()->where('sender', 'cometax')->whereNull('read_at')->count() : 0;
    $terminos = \App\Models\TermsVersion::current();
    $terminosPendientes = $cli && $terminos && ! $terminos->acceptedBy($cli) && $cli->contracts()->where('kind', 'contrato')->where('status', 'vigente')->exists()
        && ! $cli->contracts()->where('kind', 'contrato')->where('status', 'vigente')->where('terms_version_id', $terminos->id)->exists();

    $ic = [
        'home' => 'M2.25 12l8.955-8.955a1.125 1.125 0 011.59 0L21.75 12M4.5 9.75v9.375c0 .621.504 1.125 1.125 1.125H9.75v-5.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V20.25h4.125c.621 0 1.125-.504 1.125-1.125V9.75',
        'pen' => 'M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125',
        'folder' => 'M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z',
        'plus' => 'M12 4.5v15m7.5-7.5h-15',
        'warn' => 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z',
        'chat' => 'M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM2.25 12c0 4.556 4.03 8.25 9 8.25a9.764 9.764 0 002.555-.337A5.972 5.972 0 0018 20.25a6 6 0 01-1.555-.337 9.71 9.71 0 01-.2-.063M21.75 12c0-4.556-4.03-8.25-9-8.25s-9 3.694-9 8.25',
        'card' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3M3.75 6h16.5a1.5 1.5 0 011.5 1.5v9a1.5 1.5 0 01-1.5 1.5H3.75a1.5 1.5 0 01-1.5-1.5v-9a1.5 1.5 0 011.5-1.5z',
        'cal' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
        'help' => 'M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z',
    ];

    // [ruta, patrón, etiqueta, icono, insignia]
    $nav = [
        ['dashboard', 'dashboard', 'Inicio', $ic['home'], 0],
        ['client.contracts', 'client.contracts*', 'Contratos y firmas', $ic['pen'], $porFirmar],
        ['client.projects', 'client.projects*|client.reports*', 'Mis proyectos', $ic['folder'], 0],
        ['client.requests.index', 'client.requests*', 'Pedir un proyecto', $ic['plus'], 0],
        ['client.incidents', 'client.incidents*', 'Reportar un problema', $ic['warn'], 0],
        ['client.messages', 'client.messages*', 'Mensajes', $ic['chat'], $sinLeer],
        ['client.invoices', 'client.invoices', 'Pagos y facturas', $ic['card'], 0],
        ['client.calendar', 'client.calendar', 'Reuniones', $ic['cal'], 0],
        ['client.help', 'client.help|client.terms', 'Cómo trabajamos', $ic['help'], 0],
    ];
@endphp

@section('content')
<div class="flex min-h-screen">

  <aside class="hidden lg:flex w-64 shrink-0 flex-col border-r border-white/10 bg-black/40 px-4 py-7">
    <div class="flex items-center gap-3 px-2">
      <span class="text-white">@include('partials.logo', ['class' => 'h-9 w-auto'])</span>
      <div>
        <p class="text-sm font-semibold tracking-tight leading-none">{{ config('app.name') }}</p>
        <p class="font-mono text-[10px] uppercase tracking-widest text-zinc-500 mt-1">Tu portal</p>
      </div>
    </div>

    <nav class="mt-9 flex-1 space-y-1">
      @foreach ($nav as [$route, $pattern, $label, $icon, $badge])
        @php $active = request()->routeIs(...explode('|', $pattern)); @endphp
        <a href="{{ route($route) }}"
           class="flex items-center gap-3 rounded-control px-4 py-2.5 text-sm transition {{ $active ? 'bg-white text-black font-medium' : 'text-zinc-400 hover:bg-white/5 hover:text-white' }}">
          <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}" /></svg>
          <span class="flex-1">{{ $label }}</span>
          @if ($badge)
            <span class="min-w-5 rounded-full bg-violet-500 px-1.5 text-center text-[11px] font-semibold leading-5 text-white">{{ $badge }}</span>
          @endif
        </a>
      @endforeach
    </nav>

    <div class="border-t border-white/10 pt-5">
      <p class="px-2 text-sm font-medium text-zinc-200 truncate">{{ $u?->name }}</p>
      <p class="px-2 font-mono text-[10px] text-zinc-500 truncate">{{ $cli?->name }}</p>
      <form method="POST" action="{{ route('logout') }}" class="mt-3">@csrf
        <button class="w-full h-10 rounded-control border border-white/15 font-mono text-[11px] uppercase tracking-widest text-zinc-300 transition hover:border-white/30 hover:text-white">Salir</button>
      </form>
      <a href="{{ route('privacy') }}" class="mt-3 block px-2 text-[11px] text-zinc-500 underline hover:text-white">Aviso de privacidad</a>
    </div>
  </aside>

  <div class="lg:hidden fixed inset-x-0 top-0 z-20 border-b border-white/10 bg-black/80 backdrop-blur">
    <div class="flex items-center justify-between px-4 py-3">
      <span class="flex items-center gap-2 text-white">@include('partials.logo', ['class' => 'h-6 w-auto'])<span class="font-mono text-[11px] uppercase tracking-widest text-zinc-300">Tu portal</span></span>
      <form method="POST" action="{{ route('logout') }}">@csrf<button class="font-mono text-[11px] uppercase tracking-widest text-zinc-400 hover:text-white">Salir</button></form>
    </div>
    <nav class="flex gap-1 overflow-x-auto px-3 pb-3">
      @foreach ($nav as [$route, $pattern, $label, $icon, $badge])
        <a href="{{ route($route) }}" class="relative whitespace-nowrap rounded-control px-3 py-1.5 text-xs transition {{ request()->routeIs(...explode('|', $pattern)) ? 'bg-white text-black' : 'text-zinc-400 hover:text-white' }}">{{ $label }}@if ($badge)<span class="ml-1 rounded-full bg-violet-500 px-1.5 text-[10px] text-white">{{ $badge }}</span>@endif</a>
      @endforeach
    </nav>
  </div>

  <main class="flex-1 min-w-0 px-5 sm:px-6 py-10 lg:py-12 pt-32 lg:pt-12">
    <div class="mx-auto max-w-6xl">

      @if ($porFirmar && ! request()->routeIs('client.contracts*', 'dashboard'))
        <a href="{{ route('client.contracts') }}" class="mb-4 flex items-center justify-between gap-3 rounded-card border border-violet-400/40 bg-violet-500/10 px-5 py-3 text-sm text-violet-100 transition hover:bg-violet-500/20">
          <span><b>Tienes {{ $porFirmar === 1 ? 'un documento' : $porFirmar.' documentos' }} por firmar.</b> Toma unos minutos y se hace aquí mismo.</span>
          <span class="font-mono text-[11px] uppercase tracking-widest">Firmar →</span>
        </a>
      @endif
      @if ($terminosPendientes && ! request()->routeIs('client.terms'))
        <a href="{{ route('client.terms') }}" class="mb-4 flex items-center justify-between gap-3 rounded-card border border-amber-400/40 bg-amber-500/10 px-5 py-3 text-sm text-amber-100 transition hover:bg-amber-500/20">
          <span><b>Actualizamos los Términos y condiciones (v{{ $terminos->version }}).</b> Revisa qué cambia y da tu «Acepto».</span>
          <span class="font-mono text-[11px] uppercase tracking-widest">Revisar →</span>
        </a>
      @endif

      @if (session('status'))
        <div class="mb-6 rounded-control border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">{{ session('status') }}</div>
      @endif
      @if ($errors->any())
        <div class="mb-6 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200">
          <p class="font-medium">Hay datos por corregir; están marcados en rojo abajo:</p>
          <ul class="mt-1 list-disc pl-4 space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
      @endif

      @yield('client-content')
    </div>
  </main>

</div>
@endsection
