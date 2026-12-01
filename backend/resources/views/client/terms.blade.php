@extends('layouts.client')

@section('title', 'Términos y condiciones')

@section('client-content')

  <a href="{{ route('client.help') }}" class="font-mono text-[11px] uppercase tracking-widest text-zinc-500 hover:text-white">← Cómo trabajamos</a>
  <h1 class="mt-4 text-3xl font-semibold tracking-tight">Términos y condiciones</h1>

  @if (! $actual)
    <div class="mt-8 card text-sm text-zinc-400">Aún no hay una versión publicada en el portal. Los términos vigentes son los que se adjuntaron a tu contrato.</div>
  @else
    <div class="mt-8 grid gap-6 lg:grid-cols-3">
      <section class="card lg:col-span-2">
        <p class="kicker">Versión vigente</p>
        <p class="mt-2 text-xl font-semibold">{{ $actual->title }} · v{{ $actual->version }}</p>
        <p class="mt-1 text-sm text-zinc-400">Aplica desde el {{ $actual->effective_at->format('d/m/Y') }}.</p>
        @if ($actual->summary)
          <h2 class="mt-6 kicker">Qué cambia</h2>
          <p class="mt-2 whitespace-pre-line text-sm text-zinc-300">{{ $actual->summary }}</p>
        @endif
        <div class="mt-6">@include('partials.lector-pdf', ['url' => route('client.terms.pdf', $actual), 'id' => 'terminos', 'alto' => 'h-[60vh]'])</div>

        <div class="mt-6 rounded-xl border border-white/10 bg-white/[0.02] p-4 text-sm text-zinc-400">
          <p><b class="text-zinc-200">Si tienes precio congelado:</b> durante tu plazo los términos nuevos solo aplican si das tu «Acepto». Si no, sigues con los anteriores hasta renovar.</p>
          <p class="mt-2"><b class="text-zinc-200">Si estás mes a mes:</b> aplican desde el siguiente mes si no cancelas antes; si no estás de acuerdo, puedes cancelar sin penalización antes de esa fecha.</p>
          @if ($modalidad)<p class="mt-2 text-violet-200">Tu contrato vigente es {{ $modalidad === 'congelado' ? 'de precio congelado' : 'mes a mes' }}.</p>@endif
        </div>
      </section>

      <aside class="space-y-4">
        @if ($aceptacion)
          <div class="card border-emerald-400/30 bg-emerald-500/10 text-sm">
            <p class="font-medium text-emerald-200">Ya los aceptaste</p>
            <p class="mt-1 text-emerald-100/80">El {{ $aceptacion->accepted_at->timezone('America/Mexico_City')->format('d/m/Y H:i') }}, por {{ $aceptacion->user?->name }}.</p>
          </div>
        @else
          <form method="POST" action="{{ route('client.terms.accept', $actual) }}" class="card space-y-4">
            @csrf
            <label class="flex items-start gap-3 text-sm text-zinc-300"><input type="checkbox" name="acepto" value="1" class="mt-1 accent-violet-500 opacity-50" disabled data-requiere-lectura="terminos"> <span>Leí los Términos y condiciones v{{ $actual->version }} completos y los acepto en nombre de {{ auth()->user()->client->name }}.</span></label>
            <button class="btn-violet w-full opacity-50" disabled data-requiere-lectura="terminos" @disabled(session()->has('impersonator_consultant_id'))>Acepto</button>
            <p class="text-xs text-zinc-500">Se habilita al llegar al final del documento.</p>
            <p class="text-xs text-zinc-500">Queda registrado con fecha, hora e IP y te llega la confirmación por correo.</p>
          </form>
        @endif
        @if ($historial->isNotEmpty())
          <div class="card text-sm">
            <p class="kicker">Historial</p>
            <ul class="mt-3 space-y-2 text-zinc-400">
              @foreach ($historial as $h)<li>v{{ $h->termsVersion->version }} · {{ $h->accepted_at->format('d/m/Y') }} · {{ $h->user?->name }}</li>@endforeach
            </ul>
          </div>
        @endif
      </aside>
    </div>
  @endif

@endsection
