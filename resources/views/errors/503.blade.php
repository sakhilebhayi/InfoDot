@extends('errors._ecosystem-layout', ['code' => 503])

@section('title', "We'll be right back")
@section('message', "InfoDot is being updated and will be back soon. Nothing you were working on has been lost. Check back shortly.")

@section('actions')
    <a href="/" class="ix-btn ix-btn--primary">Try again</a>
@endsection
