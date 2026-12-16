<x-guest-layout title="Stop the Business Growth Digest">
    <x-jet-authentication-card>
        @if ($done)
            <x-auth.heading title="You will not get the digest" lede="Nothing else changed: account and security emails, and anything else you chose, still reach you. You can turn the digest back on any time in your notification settings." />
            <p class="ix-entry__links"><a href="{{ route('notices.preferences') }}">Notification settings</a> <a href="{{ route('digest.index') }}">Earlier editions</a></p>
        @else
            <x-auth.heading title="Stop the Business Growth Digest?" lede="You will no longer get the digest, by email or inside InfoDot. Account and security emails are not affected." />
            <form method="POST" action="{{ url()->full() }}" class="ix-entry__form">
                @csrf
                <button type="submit" class="ix-btn ix-btn--primary">Stop the digest</button>
            </form>
        @endif
    </x-jet-authentication-card>
</x-guest-layout>
