<x-guest-layout :title="'Join '.$company">
    <x-jet-authentication-card>
        <h1 class="ix-auth-title">Join {{ $company }}</h1>
        <p class="ix-entry__lede">You have been invited to join {{ $company }} on InfoDot with the role of {{ $role }}. Nothing has changed yet: you join when you press the button.</p>

        <form class="ix-entry__form" method="POST" action="{{ $joinUrl }}">
            @csrf
            <x-jet-button class="ix-entry__go">Join {{ $company }}</x-jet-button>
        </form>
        <p class="ix-hint">You are signed in as {{ auth()->user()->email }}. Joining lets {{ $company }} see your name and email address, and gives you the access its role allows. You can leave the company later from its people page.</p>
        <p class="ix-entry__links"><a href="{{ route('dashboard') }}">Not now, go to InfoDot</a></p>
    </x-jet-authentication-card>
</x-guest-layout>
