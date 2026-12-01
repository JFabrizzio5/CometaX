@php
    $tonos = [
        'borrador' => 'border-zinc-500/30 bg-zinc-500/10 text-zinc-300',
        'enviado' => 'border-violet-400/40 bg-violet-500/15 text-violet-200',
        'firmado' => 'border-sky-400/40 bg-sky-500/10 text-sky-200',
        'vigente' => 'border-emerald-400/40 bg-emerald-500/10 text-emerald-200',
        'rechazado' => 'border-amber-400/40 bg-amber-500/10 text-amber-200',
        'cancelado' => 'border-red-400/30 bg-red-500/10 text-red-300',
        'enviada' => 'border-violet-400/40 bg-violet-500/15 text-violet-200',
        'en_revision' => 'border-sky-400/40 bg-sky-500/10 text-sky-200',
        'cotizada' => 'border-amber-400/40 bg-amber-500/10 text-amber-200',
        'aceptada' => 'border-emerald-400/40 bg-emerald-500/10 text-emerald-200',
        'rechazada' => 'border-red-400/30 bg-red-500/10 text-red-300',
        'cancelada' => 'border-zinc-500/30 bg-zinc-500/10 text-zinc-400',
        'nuevo' => 'border-violet-400/40 bg-violet-500/15 text-violet-200',
        'convertido' => 'border-emerald-400/40 bg-emerald-500/10 text-emerald-200',
        'descartado' => 'border-zinc-500/30 bg-zinc-500/10 text-zinc-400',
    ];
@endphp
<span class="chip shrink-0 {{ $tonos[$estado] ?? 'border-zinc-500/30 bg-zinc-500/10 text-zinc-300' }}">{{ $texto ?? str_replace('_', ' ', $estado) }}</span>
