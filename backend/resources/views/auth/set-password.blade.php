@extends('layouts.app')

@section('title', 'Crea tu contraseña')

@section('content')
@component('partials.auth-shell')
  <h1 class="text-2xl font-semibold tracking-tight">Crea tu contraseña</h1>
  <p class="mt-2 text-sm text-zinc-400">Para <b class="text-white">{{ $user->email }}</b>. Mínimo 8 caracteres.</p>
  <form method="POST" action="{{ $action }}" class="mt-6 space-y-4">
    @csrf
    <div><label class="lbl">Contraseña</label><input type="password" name="password" class="inp" required autofocus autocomplete="new-password"></div>
    <div><label class="lbl">Repítela</label><input type="password" name="password_confirmation" class="inp" required autocomplete="new-password"></div>
    <button class="btn-pri h-12 w-full">Guardar y entrar</button>
  </form>
@endcomponent
@endsection
