@extends('layouts.client')

@section('title', 'Contratos y firmas')

@section('client-content')

  <div>
    <p class="kicker">Contratos y firmas</p>
    <h1 class="mt-2 text-3xl font-semibold tracking-tight">Tus documentos</h1>
    <p class="mt-2 max-w-2xl text-sm text-zinc-400">Aquí firmas tu contrato, las fichas de cada proyecto y las órdenes de servicio. Todo se firma en línea y te llega por correo; ningún trabajo empieza sin su documento firmado.</p>
  </div>

  <div class="mt-8 grid gap-4 sm:grid-cols-2">
    @forelse ($contracts as $c)
      <a href="{{ route('client.contracts.show', $c) }}" class="card flex flex-col transition hover:border-violet-400/40 {{ $c->isSignable() ? 'border-violet-400/40 bg-violet-500/[0.07]' : '' }}">
        <div class="flex items-start justify-between gap-3">
          <div>
            <p class="kicker">{{ $c->kindLabel() }} · {{ $c->folio }}</p>
            <p class="mt-2 font-medium">{{ $c->title }}</p>
          </div>
          @include('partials.estado', ['estado' => $c->status, 'texto' => $c->statusLabel()])
        </div>
        <p class="mt-4 flex-1 text-sm text-zinc-400">
          @switch($c->status)
            @case('enviado') Listo para que lo llenes y firmes. @break
            @case('rechazado') Nos falta una corrección antes de aceptarlo. @break
            @case('firmado') Lo firmaste el {{ $c->signed_at?->format('d/m/Y') }}. Lo estamos revisando. @break
            @case('vigente') Vigente desde el {{ $c->accepted_at?->format('d/m/Y') }}. @break
            @default Cancelado.
          @endswitch
        </p>
        <span class="mt-4 font-mono text-[11px] uppercase tracking-widest {{ $c->isSignable() ? 'text-violet-200' : 'text-zinc-500' }}">{{ $c->isSignable() ? 'Llenar y firmar →' : 'Ver y descargar →' }}</span>
      </a>
    @empty
      <div class="sm:col-span-2 card text-center text-sm text-zinc-400">
        Todavía no hay documentos para firmar. Cuando CometaX te envíe tu contrato te llega un correo y aparece aquí.
      </div>
    @endforelse
  </div>

  @if ($documents->isNotEmpty())
    <section class="mt-10">
      <h2 class="kicker">Otros documentos</h2>
      <div class="mt-4 grid gap-3 sm:grid-cols-2">
        @foreach ($documents as $document)
          <div class="card">
            <p class="text-sm font-medium">{{ $document->title }}</p>
            <p class="mt-1 text-xs text-zinc-500">{{ $document->version ? 'v'.$document->version.' · ' : '' }}{{ $document->signed_date?->format('d/m/Y') }}</p>
            @if ($document->file_path && str_starts_with($document->file_path, 'http'))
              <a href="{{ $document->file_path }}" target="_blank" rel="noopener" class="mt-3 inline-flex text-xs text-violet-300 underline">Ver documento</a>
            @endif
          </div>
        @endforeach
      </div>
    </section>
  @endif

@endsection
