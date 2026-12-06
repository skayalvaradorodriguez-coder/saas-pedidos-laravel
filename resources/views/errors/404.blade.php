@extends('layouts.app')
@section('title', 'No encontrado')
@section('content')
    <div class="card" style="max-width:560px;margin:0 auto">
        <h1>404 · No encontrado</h1>
        <p>{{ $exception->getMessage() && ! str_contains($exception->getMessage(), 'No query results') ? $exception->getMessage() : 'La página o el registro no existe en esta tienda.' }}</p>
        <p><a href="{{ isset($currentTenant) ? route('catalog') : route('home') }}">Volver</a></p>
    </div>
@endsection
