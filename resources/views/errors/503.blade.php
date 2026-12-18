{{-- Spec 001, R10: maintenance mode. No link to Inicio: while the app is down, "/" answers 503 too. --}}
{{-- R4: the inline colors are in errors/static-layout and copy the R4 table in specs/001-frontend-foundation/spec.md. --}}
@extends('errors.static-layout')

@section('title', __('Service Unavailable'))

@section('content')
    <h1>{{ __('Service Unavailable') }}</h1>
    <p>{{ __('Please try again in a few minutes.') }}</p>
@endsection
