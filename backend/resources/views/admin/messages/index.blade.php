@extends('layouts.admin')

@section('title', 'Mensajes')

@section('admin-content')

  <p class="kicker">Clientes y firmas</p>
  <h1 class="mt-1 text-2xl font-semibold tracking-tight">Mensajes con clientes</h1>
  <p class="mt-1 text-sm text-zinc-400">Lo que escribas aparece en el portal del cliente y le llega por correo (con copia oculta a {{ config('cometax.buzon') }}).</p>

  <div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="card lg:col-span-2">
      <p class="kicker">Conversaciones</p>
      <ul class="mt-3 divide-y divide-white/5">
        @forelse ($conversaciones as $m)
          <li>
            <a href="{{ route('admin.messages.show', $m->client) }}" class="flex items-center justify-between gap-3 py-3 hover:bg-white/[0.02]">
              <div class="min-w-0">
                <p class="font-medium">{{ $m->client->name }}</p>
                <p class="truncate text-sm text-zinc-400">{{ $m->sender === 'cometax' ? 'Tú: ' : '' }}{{ $m->subject ? $m->subject.' — ' : '' }}{{ \Illuminate\Support\Str::limit($m->body, 90) }}</p>
              </div>
              <div class="shrink-0 text-right">
                <p class="text-xs text-zinc-500">{{ $m->created_at->format('d/m H:i') }}</p>
                @if ($sinLeer[$m->client_id] ?? 0)<span class="mt-1 inline-block rounded-full bg-violet-500 px-2 text-[11px] font-semibold text-white">{{ $sinLeer[$m->client_id] }}</span>@endif
              </div>
            </a>
          </li>
        @empty
          <li class="py-8 text-center text-sm text-zinc-500">Sin conversaciones todavía.</li>
        @endforelse
      </ul>
    </section>

    <form method="POST" action="{{ route('admin.messages.broadcast') }}" class="card space-y-3 self-start">
      @csrf
      <p class="kicker">Nuevo mensaje</p>
      <label class="lbl">Para</label>
      <select name="clients[]" multiple size="6" class="inp">
        <option value="todos">— Todos los clientes —</option>
        @foreach ($clients as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
      </select>
      <p class="hint">Cmd/Ctrl + clic para elegir varios. Cada cliente lo ve en su propia bandeja.</p>
      <label class="lbl">Asunto</label><input name="subject" class="inp" required>
      <label class="lbl">Mensaje</label><textarea name="body" rows="5" class="inp" required></textarea>
      <button class="btn-violet w-full">Enviar</button>
    </form>
  </div>

@endsection
