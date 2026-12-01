@extends('layouts.client')

@section('title', 'Mensajes')

@section('client-content')

  <div>
    <p class="kicker">Mensajes</p>
    <h1 class="mt-2 text-3xl font-semibold tracking-tight">Conversación con CometaX</h1>
    <p class="mt-2 max-w-2xl text-sm text-zinc-400">Lo que escribas aquí nos llega también por correo a {{ config('cometax.buzon') }}, así queda registro. Para algo que no funciona usa <a href="{{ route('client.incidents') }}" class="text-violet-300 underline">Reportar un problema</a>; para algo nuevo, <a href="{{ route('client.requests.create') }}" class="text-violet-300 underline">Pedir un proyecto</a>.</p>
  </div>

  <div class="mt-8 grid gap-6 lg:grid-cols-3">
    <section class="card lg:col-span-2">
      <div class="max-h-[60vh] space-y-4 overflow-y-auto pr-1" id="hilo">
        @forelse ($messages as $m)
          <div class="flex {{ $m->sender === 'cliente' ? 'justify-end' : '' }}">
            <div class="max-w-[85%] rounded-2xl px-4 py-3 {{ $m->sender === 'cliente' ? 'bg-violet-600/80 text-white' : 'border border-white/10 bg-white/[0.04]' }}">
              @if ($m->subject)<p class="text-sm font-semibold">{{ $m->subject }}</p>@endif
              <p class="whitespace-pre-line text-sm">{{ $m->body }}</p>
              <p class="mt-2 text-[11px] {{ $m->sender === 'cliente' ? 'text-violet-100/70' : 'text-zinc-500' }}">{{ $m->authorName() }} · {{ $m->created_at->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</p>
            </div>
          </div>
        @empty
          <p class="py-10 text-center text-sm text-zinc-500">Todavía no hay mensajes. Escríbenos lo que necesites.</p>
        @endforelse
      </div>
    </section>

    <form method="POST" action="{{ route('client.messages.store') }}" class="card space-y-4 self-start">
      @csrf
      <div><label class="lbl">Asunto (opcional)</label><input name="subject" value="{{ old('subject') }}" class="inp"></div>
      <div><label class="lbl">Mensaje</label><textarea name="body" rows="6" class="inp" required>{{ old('body') }}</textarea></div>
      <button class="btn-violet w-full">Enviar</button>
      <p class="text-xs text-zinc-500">Respondemos {{ config('cometax.horario') }}.</p>
    </form>
  </div>

<script>const h = document.getElementById('hilo'); if (h) h.scrollTop = h.scrollHeight;</script>
@endsection
