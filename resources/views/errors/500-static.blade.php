{{-- Spec 001, R10: fallback for the 500 page when the Inertia page cannot be rendered. --}}
{{-- R4: the inline colors are in errors/static-layout and copy the R4 table in specs/001-frontend-foundation/spec.md. --}}
@extends('errors.static-layout')

@section('title', __('Something went wrong'))

@section('content')
    <h1>{{ __('Something went wrong') }}</h1>
    <p>{{ __('Please try again in a few minutes.') }}</p>
    <a href="/">{{ __('Go to home') }}</a>
@endsection
