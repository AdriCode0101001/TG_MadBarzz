@extends('layouts.auth')
@section('contenido')

<div class="mb-auth">
  <div class="mb-auth__wrap">

    <div class="mb-auth__visual">
      @php $loginBg = \App\Services\ImagenHomeService::fondoLogin(); @endphp
      <div class="bg" style="background-image:url('{{ $loginBg['url'] }}'); background-position: {{ $loginBg['pos'] }};"></div>
      <div class="ov"></div>
      <div class="mb-auth-logo"><img src="{{ \App\Services\ImagenHomeService::logoTexto() }}" alt="MadBarzz"></div>
      <div class="mb-auth-quote">
        <h2>Confirmá que<br>sos vos.</h2>
        <p>Es una zona segura — confirmá tu contraseña antes de continuar.</p>
      </div>
    </div>

    <div class="mb-auth__form">
      <div class="mb-auth-card">
        <h1 class="mb-auth-h">Confirmar contraseña</h1>
        <p class="mb-auth-sub">Esta es un área segura de la aplicación. Confirmá tu contraseña antes de continuar.</p>

        <form method="POST" action="{{ route('password.confirm') }}">
          @csrf
          <label for="password">Contraseña</label>
          <div class="mb-input mb-input--no-icon">
            <input type="password" name="password" id="password" placeholder="••••••••" required autofocus autocomplete="current-password">
            <i class="fa-solid fa-eye mb-pass-toggle" data-target="password" title="Mostrar/ocultar"></i>
          </div>
          @error('password')<div class="mb-err">{{ $message }}</div>@enderror

          <button type="submit" class="mb-submit"><i class="fa-solid fa-lock me-2"></i> Confirmar</button>
        </form>

        <p class="mb-auth-foot"><a href="{{ route('dashboard') }}"><i class="fa-solid fa-arrow-left me-1"></i> Volver al panel sin confirmar</a></p>

        <form method="POST" action="{{ route('logout') }}">
          @csrf
          <button type="submit" class="mb-submit"><i class="fa-solid fa-right-from-bracket me-2"></i> Cerrar sesión</button>
        </form>
      </div>
    </div>

  </div>
</div>
@endsection
