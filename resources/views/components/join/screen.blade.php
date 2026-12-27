@props(['title', 'number', 'lede' => null, 'back' => null])
{{-- Guided onboarding G2: one screen of joining. One question each, how far along it is, and the way back. --}}
<x-guest-layout :title="$title">
    <x-jet-authentication-card>
        @if (request()->boolean('verified'))
            <p class="ix-alert ix-join__ok" role="status">Your email address is confirmed.</p>
        @endif
        <div class="ix-join__bar">
            @if ($back)<a class="ix-back" href="{{ $back }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>Back</a>@endif
            <span class="ix-join__count">{{ $number }} of 5</span>
        </div>
        <h1 class="ix-auth-title">{{ $title }}</h1>
        @if ($lede)<p class="ix-entry__lede">{{ $lede }}</p>@endif
        @if ($errors->any())<div class="ix-error" role="alert"><p>{{ $errors->first() }}</p></div>@endif
        {{ $slot }}
    </x-jet-authentication-card>
</x-guest-layout>
