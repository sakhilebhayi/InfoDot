{{-- The kinds of business to pick from, one tap each. --}}
<form method="POST" action="{{ route('joining.kind.save') }}">
    @csrf
    <ul class="ix-join__list">
        @foreach ($kinds as $key => $kind)
            <li><button type="submit" name="kind" value="{{ $key }}" class="ix-join__pick"@if ($chosen['key'] === $key) aria-current="true"@endif>
                <span><b>{{ $kind['name'] }}</b></span><span class="material-symbols-rounded" aria-hidden="true">{{ $chosen['key'] === $key ? 'check' : 'chevron_right' }}</span>
            </button></li>
        @endforeach
    </ul>
</form>
