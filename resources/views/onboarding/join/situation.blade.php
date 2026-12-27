<x-join.screen title="What brings you here?" number="1" lede="Four short questions, then your first piece of real work. Only this one needs an answer.">
    <form method="POST" action="{{ route('joining.situation.save') }}">
        @csrf
        <ul class="ix-join__list">
            @foreach ($situations as $key => $situation)
                <li><button type="submit" name="situation" value="{{ $key }}" class="ix-join__pick">
                    <span><b>{{ $situation['label'] }}</b><span class="ix-hint">{{ $situation['hint'] }}@if ($likely === $key) <span class="ix-join__was">You said this before.</span>@endif</span></span>
                    <span class="material-symbols-rounded" aria-hidden="true">chevron_right</span>
                </button></li>
            @endforeach
        </ul>
    </form>
    <p class="ix-entry__links"><a href="{{ route('dashboard') }}">Skip for now</a></p>
</x-join.screen>
