@extends('layouts.client')

@section('title', 'Nueva petición')

@section('client-content')

  <a href="{{ route('client.requests.index') }}" class="font-mono text-[11px] uppercase tracking-widest text-zinc-500 hover:text-white">← Tus peticiones</a>
  <h1 class="mt-4 text-3xl font-semibold tracking-tight">Nueva petición</h1>
  <p class="mt-2 max-w-2xl text-sm text-zinc-400">Mientras más claro, más rápido te mandamos la ficha. No hace falta lenguaje técnico.</p>

  <form method="POST" action="{{ route('client.requests.store') }}" class="mt-8 grid gap-6 lg:grid-cols-3">
    @csrf
    <div class="space-y-6 lg:col-span-2">
      <section class="card space-y-5">
        <div>
          <span class="lbl">¿Qué necesitas?</span>
          <div class="mt-2 grid gap-2 sm:grid-cols-2">
            @foreach (\App\Models\ProjectRequest::KINDS as $k => $t)
              <label class="opt"><input type="radio" name="kind" value="{{ $k }}" class="accent-violet-500" @checked(old('kind', $kind) === $k)> {{ $t }}</label>
            @endforeach
          </div>
        </div>
        @if ($projects->isNotEmpty())
          <div><label class="lbl">¿Sobre qué sistema o proyecto? (opcional)</label>
            <select name="project_id" class="inp"><option value="">Ninguno / algo nuevo</option>@foreach ($projects as $p)<option value="{{ $p->id }}" @selected(old('project_id') == $p->id)>{{ $p->name }}</option>@endforeach</select>
          </div>
        @endif
        <div><label class="lbl">Nombre corto</label><input name="title" value="{{ old('title') }}" class="inp" placeholder="Ej. Módulo de cotizaciones para vendedores" required></div>
        <div><label class="lbl">¿Qué debe lograr?</label><textarea name="objective" rows="3" class="inp" placeholder="El resultado que esperas, en una o dos frases." required>{{ old('objective') }}</textarea></div>
        <div><label class="lbl">Detalles (opcional)</label><textarea name="description" rows="5" class="inp" placeholder="Quién lo va a usar, cómo lo hacen hoy, qué les duele, ejemplos…">{{ old('description') }}</textarea></div>
        <div><label class="lbl">¿Qué esperas recibir? (opcional)</label><textarea name="deliverables" rows="3" class="inp" placeholder="Pantallas, reportes, una integración con…">{{ old('deliverables') }}</textarea></div>
      </section>
    </div>
    <aside class="space-y-4">
      <section class="card space-y-4">
        <div><label class="lbl">¿Para cuándo lo necesitas? (opcional)</label><input type="date" name="wanted_by" value="{{ old('wanted_by') }}" class="inp"></div>
        <div><label class="lbl">Presupuesto aproximado (opcional)</label><input name="budget" value="{{ old('budget') }}" class="inp" placeholder="Ej. dentro del plan / hasta $30,000"></div>
        <div>
          <span class="lbl">Prioridad</span>
          <div class="mt-2 grid gap-2">
            @foreach (['normal' => 'Normal', 'alta' => 'Alta', 'urgente' => 'Urgente'] as $v => $t)
              <label class="opt"><input type="radio" name="priority" value="{{ $v }}" class="accent-violet-500" @checked(old('priority', 'normal') === $v)> {{ $t }}</label>
            @endforeach
          </div>
        </div>
      </section>
      <p class="text-xs text-zinc-500">Esto <b>no</b> es una orden de trabajo todavía: es tu petición formal. El trabajo empieza cuando firmas la ficha u orden que te enviamos. Cambiar el enfoque de un proyecto en curso cuenta como proyecto nuevo.</p>
      <button class="btn-violet h-12 w-full">Enviar petición</button>
    </aside>
  </form>

@endsection
