@extends('errors._ecosystem-layout', ['code' => 422])

{{-- The app's own refusal (abort(422, '...')) is shown as written; without one, general words. Laravel has no page for 422. --}}
@section('title', 'That could not be accepted')
@section('message', (isset($exception) && trim((string) $exception->getMessage()) !== '') ? $exception->getMessage() : 'Something in what was sent could not be used. Go back, check it and try again.')

@section('actions')
    <a href="{{ url()->previous() === url()->current() ? '/' : url()->previous() }}" class="ix-btn ix-btn--primary">Go back</a>
    <a href="/" class="ix-btn ix-btn--ghost">Go home</a>
@endsection
