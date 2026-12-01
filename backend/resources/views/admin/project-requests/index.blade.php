@extends('layouts.admin')

@section('title', 'Peticiones de proyecto')

@section('admin-content')

  <p class="kicker">Clientes y firmas</p>
  <h1 class="mt-1 text-2xl font-semibold tracking-tight">Peticiones de proyecto</h1>
  <p class="mt-1 text-sm text-zinc-400">Cada petición se contesta con una ficha de proyecto (en cupo) o una orden de servicio (extra) que el cliente firma en el portal.</p>

  <div class="mt-5 flex flex-wrap gap-2 text-xs">
    @foreach (['abiertas' => 'Abiertas', 'aceptada' => 'Aprobadas', 'rechazada' => 'No proceden', 'todas' => 'Todas'] as $k => $t)
      <a href="{{ route('admin.project-requests.index', ['estado' => $k]) }}" class="rounded-full border px-3 py-1.5 {{ $estado === $k ? 'border-white bg-white text-black' : 'border-white/15 text-zinc-400 hover:text-white' }}">{{ $t }}</a>
    @endforeach
  </div>

  <div class="mt-5 overflow-x-auto rounded-card border border-white/10">
    <table class="w-full text-sm">
      <thead class="bg-white/[0.03] text-left font-mono text-[10px] uppercase tracking-widest text-zinc-500"><tr><th class="px-4 py-3">#</th><th class="px-4 py-3">Cliente</th><th class="px-4 py-3">Petición</th><th class="px-4 py-3">Prioridad</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3">Fecha</th></tr></thead>
      <tbody class="divide-y divide-white/5">
        @forelse ($requests as $r)
          <tr class="hover:bg-white/[0.02]">
            <td class="px-4 py-3 font-mono"><a class="hover:underline" href="{{ route('admin.project-requests.show', $r) }}">{{ $r->id }}</a></td>
            <td class="px-4 py-3">{{ $r->client->name }}</td>
            <td class="px-4 py-3"><a class="hover:underline" href="{{ route('admin.project-requests.show', $r) }}">{{ $r->title }}</a><p class="text-xs text-zinc-500">{{ $r->kindLabel() }}</p></td>
            <td class="px-4 py-3 {{ $r->priority === 'urgente' ? 'text-red-300' : ($r->priority === 'alta' ? 'text-amber-300' : 'text-zinc-400') }}">{{ $r->priority }}</td>
            <td class="px-4 py-3">@include('partials.estado', ['estado' => $r->status, 'texto' => $r->statusLabel()])</td>
            <td class="px-4 py-3 text-xs text-zinc-500">{{ $r->created_at->format('d/m/Y') }}</td>
          </tr>
        @empty
          <tr><td colspan="6" class="px-4 py-10 text-center text-zinc-500">Sin peticiones.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  <div class="mt-4">{{ $requests->links() }}</div>

@endsection
