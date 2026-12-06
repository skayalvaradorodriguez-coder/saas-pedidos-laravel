@extends('layouts.app')
@section('title', 'Registro')
@section('content')
    <div class="card" style="max-width:420px;margin:0 auto">
        <h1>Crear cuenta en {{ $currentTenant->name }}</h1>
        <form method="POST" action="{{ route('register.store') }}">
            @csrf
            <label for="name">Nombre</label>
            <input id="name" name="name" value="{{ old('name') }}" required>
            @error('name')<div class="error">{{ $message }}</div>@enderror
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required>
            @error('email')<div class="error">{{ $message }}</div>@enderror
            <label for="password">Contraseña (mínimo 8)</label>
            <input id="password" type="password" name="password" required>
            @error('password')<div class="error">{{ $message }}</div>@enderror
            <label for="password_confirmation">Repetir contraseña</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required>
            <p><button class="btn" type="submit">Crear cuenta</button></p>
        </form>
    </div>
@endsection
