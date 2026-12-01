@extends('layouts.app')

@section('title', 'Olvidé mi contraseña')

@section('content')
@component('partials.auth-shell')
  <h1 class="text-2xl font-semibold tracking-tight">¿Olvidaste tu contraseña?</h1>
  <p class="mt-2 text-sm text-zinc-400">Escribe tu correo y te mandamos un enlace para crear una nueva.</p>
  <form method="POST" action="{{ route('password.client.email') }}" class="mt-6 space-y-4">
    @csrf
    <div><label class="lbl">Correo</label><input type="email" name="email" value="{{ old('email') }}" class="inp" required autofocus></div>
    <button class="btn-pri h-12 w-full">Enviarme el enlace</button>
  </form>
  <p class="mt-5 text-center text-sm text-zinc-400"><a href="{{ route('login') }}" class="text-white underline underline-offset-4">Volver a entrar</a></p>
@endcomponent
@endsection
