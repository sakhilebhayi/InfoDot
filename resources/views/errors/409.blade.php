@extends('errors._ecosystem-layout', ['code' => 409])

{{-- The app's own refusal (abort(409, '...')) is shown as written; without one, general words. Laravel has no page for 409. --}}
@section('title', 'This could not be done as things stand')
@section('message', (isset($exception) && trim((string) $exception->getMessage()) !== '') ? $exception->getMessage() : 'Something changed since the page was opened. Go back, check the page and try again.')

@section('actions')
    <a href="{{ url()->previous() === url()->current() ? '/' : url()->previous() }}" class="ix-btn ix-btn--primary">Go back</a>
    <a href="/" class="ix-btn ix-btn--ghost">Go home</a>
@endsection
