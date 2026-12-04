<x-guest-layout title="Stop the guidance emails">
    <x-jet-authentication-card>
        @if ($done)
            <x-auth.heading title="You will not get these guidance emails" lede="Nothing else changed: account protection emails and anything you asked for still reach you. You can turn them back on any time in your notification settings." />
            <p class="ix-entry__links"><a href="{{ route('notices.preferences') }}">Notification settings</a></p>
        @else
            <x-auth.heading title="Stop the guidance emails?" lede="You will no longer get emails about next steps for your business. Account protection emails and anything you asked for are not affected." />
            <form method="POST" action="{{ url()->full() }}" class="ix-entry__form">
                @csrf
                <button type="submit" class="ix-btn ix-btn--primary">Stop these emails</button>
            </form>
        @endif
    </x-jet-authentication-card>
</x-guest-layout>
