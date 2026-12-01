@extends('layouts.admin')

@section('title', 'Solicitudes de cuenta')

@section('admin-content')

  <p class="kicker">Clientes y firmas</p>
  <h1 class="mt-1 text-2xl font-semibold tracking-tight">Solicitudes de cuenta</h1>
  <p class="mt-1 text-sm text-zinc-400">Llegan desde <a class="underline" target="_blank" href="{{ route('account-request.create') }}">/solicitar-cuenta</a>. Al aprobar se crea el cliente y le llega un enlace para crear su contraseña.</p>

  <div class="mt-5 flex gap-2 text-xs">
    @foreach (['nuevo' => 'Nuevas ('.$nuevas.')', 'convertido' => 'Aprobadas', 'descartado' => 'Descartadas', 'todas' => 'Todas'] as $k => $t)
      <a href="{{ route('admin.requests.index', ['estado' => $k]) }}" class="rounded-full border px-3 py-1.5 {{ $estado === $k ? 'border-white bg-white text-black' : 'border-white/15 text-zinc-400 hover:text-white' }}">{{ $t }}</a>
    @endforeach
  </div>

  <div class="mt-5 space-y-4">
    @forelse ($leads as $l)
      <div class="card">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="font-medium">{{ $l->name }}{{ $l->company ? ' · '.$l->company : '' }}</p>
            <p class="text-sm text-zinc-400">{{ $l->email }}{{ $l->phone ? ' · '.$l->phone : '' }}</p>
            <p class="mt-1 text-xs text-zinc-500">{{ $l->interest }} · {{ $l->created_at->format('d/m/Y H:i') }} · IP {{ $l->ip }}</p>
          </div>
          @include('partials.estado', ['estado' => $l->status])
        </div>
        <p class="mt-3 whitespace-pre-line text-sm text-zinc-300">{{ $l->message }}</p>
        @if ($l->status === 'nuevo')
          <p class="mt-4 rounded-xl border border-white/10 bg-white/[0.02] px-4 py-3 text-xs text-zinc-400">
            <b class="text-zinc-200">Al aprobar:</b> se crea el cliente con este correo como administrador, le llega un enlace para crear su contraseña y pasas directo a preparar su contrato. Un solo clic basta.
          </p>
          <div class="mt-4 flex flex-wrap items-end gap-3 border-t border-white/10 pt-4">
            <form method="POST" action="{{ route('admin.requests.approve', $l) }}" class="flex flex-wrap items-end gap-2">@csrf
              <div><label class="lbl">Nombre del cliente (razón social)</label><input name="client_name" value="{{ $l->company ?: $l->name }}" class="inp !mt-1 w-72" required></div>
              <button class="btn-violet">Aprobar y enviar acceso</button>
            </form>
            <form method="POST" action="{{ route('admin.requests.reject', $l) }}" class="flex flex-wrap items-end gap-2">@csrf
              <input name="motivo" class="inp !mt-0 w-56" placeholder="Motivo (opcional)">
              <label class="flex items-center gap-1.5 text-xs text-zinc-400"><input type="checkbox" name="avisar" value="1" class="accent-violet-500"> avisarle</label>
              <button class="btn">Descartar</button>
            </form>
          </div>
        @elseif ($l->client)
          <div class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('admin.contracts.create', ['tipo' => 'contrato', 'client' => $l->client_id]) }}" class="btn-violet h-9">Preparar su contrato</a>
            <a href="{{ route('admin.clients.show', $l->client) }}" class="btn h-9">Ver cliente</a>
          </div>
        @endif
      </div>
    @empty
      <div class="card text-center text-sm text-zinc-500">No hay solicitudes aquí.</div>
    @endforelse
  </div>
  <div class="mt-4">{{ $leads->links() }}</div>

@endsection
