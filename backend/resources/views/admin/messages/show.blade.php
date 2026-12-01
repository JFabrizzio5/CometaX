@extends('layouts.admin')

@section('title', 'Mensajes · '.$client->name)

@section('admin-content')

  <a href="{{ route('admin.messages.index') }}" class="font-mono text-[11px] uppercase tracking-widest text-zinc-500 hover:text-white">← Mensajes</a>
  <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
    <div>
      <h1 class="text-2xl font-semibold tracking-tight">{{ $client->name }}</h1>
      <p class="mt-1 text-sm text-zinc-400">Le llega a: {{ collect($client->notifiableUsers())->pluck('email')->push($client->contact_email)->filter()->unique()->implode(', ') ?: 'sin correo' }}</p>
    </div>
    <form method="POST" action="{{ route('admin.clients.impersonate', $client) }}">@csrf<button class="btn">Ver su portal</button></form>
  </div>

  <div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="card lg:col-span-2">
      <div class="max-h-[62vh] space-y-4 overflow-y-auto pr-1" id="hilo">
        @forelse ($messages as $m)
          <div class="flex {{ $m->sender === 'cometax' ? 'justify-end' : '' }}">
            <div class="max-w-[85%] rounded-2xl px-4 py-3 {{ $m->sender === 'cometax' ? 'bg-violet-600/80 text-white' : 'border border-white/10 bg-white/[0.04]' }}">
              @if ($m->subject)<p class="text-sm font-semibold">{{ $m->subject }}</p>@endif
              <p class="whitespace-pre-line text-sm">{{ $m->body }}</p>
              <p class="mt-2 text-[11px] opacity-70">{{ $m->authorName() }} · {{ $m->created_at->timezone('America/Mexico_City')->format('d/m/Y H:i') }}{{ $m->emailed_at ? ' · correo enviado' : '' }}{{ $m->sender === 'cometax' && $m->read_at ? ' · leído' : '' }}</p>
            </div>
          </div>
        @empty
          <p class="py-10 text-center text-sm text-zinc-500">Sin mensajes.</p>
        @endforelse
      </div>
    </section>
    <form method="POST" action="{{ route('admin.messages.store', $client) }}" class="card space-y-3 self-start">
      @csrf
      <label class="lbl">Asunto (opcional)</label><input name="subject" class="inp">
      <label class="lbl">Mensaje</label><textarea name="body" rows="7" class="inp" required></textarea>
      <button class="btn-violet w-full">Enviar</button>
    </form>
  </div>
<script>const h = document.getElementById('hilo'); if (h) h.scrollTop = h.scrollHeight;</script>
@endsection
