@extends('layouts.admin')

@section('title', 'Términos y condiciones')

@section('admin-content')

  <p class="kicker">Clientes y firmas</p>
  <h1 class="mt-1 text-2xl font-semibold tracking-tight">Términos y condiciones</h1>
  <p class="mt-1 max-w-3xl text-sm text-zinc-400">Sube cada versión como PDF. Al publicarla, los contratos nuevos la usan y los clientes ven el aviso para dar su «Acepto». Recuerda la regla: <b class="text-zinc-200">mes a mes</b> aplica con 2 semanas de aviso si no cancelan; <b class="text-zinc-200">precio congelado</b> solo con su «Acepto».</p>

  <div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="card lg:col-span-2">
      <p class="kicker">Versiones</p>
      <ul class="mt-3 divide-y divide-white/5">
        @forelse ($versions as $v)
          <li class="flex flex-wrap items-center justify-between gap-3 py-4">
            <div>
              <p class="font-medium">v{{ $v->version }} · {{ $v->title }} @if ($actual?->is($v))<span class="chip ml-2 border-emerald-400/40 text-emerald-200">vigente</span>@endif</p>
              <p class="text-xs text-zinc-500">Aplica desde {{ $v->effective_at->format('d/m/Y') }} · {{ $v->published_at ? 'publicada '.$v->published_at->format('d/m/Y') : 'borrador' }} · aceptada por {{ $v->acceptances_count }}/{{ $totalClientes }} clientes</p>
              <p class="break-all font-mono text-[10px] text-zinc-600">SHA-256 {{ $v->sha256 }}</p>
            </div>
            <div class="flex items-center gap-2">
              <a target="_blank" href="{{ route('admin.terms.pdf', $v) }}" class="btn h-9">PDF</a>
              @unless ($v->published_at)
                <form method="POST" action="{{ route('admin.terms.publish', $v) }}" class="flex items-center gap-2" onsubmit="return confirm('¿Publicar v{{ $v->version }}?')">@csrf
                  <label class="flex items-center gap-1.5 text-xs text-zinc-400"><input type="checkbox" name="avisar" value="1" checked class="accent-violet-500"> avisar por correo</label>
                  <button class="btn-violet h-9">Publicar</button>
                </form>
              @endunless
            </div>
          </li>
        @empty
          <li class="py-8 text-center text-sm text-zinc-500">Sube la v1.0 vigente para que los contratos la citen con su huella.</li>
        @endforelse
      </ul>
    </section>
    <form method="POST" action="{{ route('admin.terms.store') }}" enctype="multipart/form-data" class="card space-y-3 self-start">
      @csrf
      <p class="kicker">Nueva versión</p>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="lbl">Versión</label><input name="version" class="inp" placeholder="1.1" required></div>
        <div><label class="lbl">Aplica desde</label><input type="date" name="effective_at" value="{{ now()->addDays(14)->toDateString() }}" class="inp" required></div>
      </div>
      <div><label class="lbl">Título</label><input name="title" value="Términos y condiciones de servicio" class="inp" required></div>
      <div><label class="lbl">Qué cambia (lo ve el cliente)</label><textarea name="summary" rows="4" class="inp"></textarea></div>
      <div><label class="lbl">PDF</label><input type="file" name="file" accept="application/pdf" class="mt-2 block w-full text-sm text-zinc-300 file:mr-3 file:rounded-control file:border-0 file:bg-white file:px-3 file:py-2 file:text-sm file:font-semibold file:text-black" required></div>
      <button class="btn-pri w-full">Guardar borrador</button>
      <p class="hint">Mes a mes: pon la fecha al menos 14 días después del aviso.</p>
    </form>
  </div>

@endsection
