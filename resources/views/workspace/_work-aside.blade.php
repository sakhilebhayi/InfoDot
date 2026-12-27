{{-- What was set aside, and the way to bring it back. --}}
<details class="ix-yd-work__more" data-work-aside>
    <summary>Set aside: {{ $work['aside']->count() }}</summary>
    <ol>
        @foreach ($work['aside'] as $line)
            @php($choice = $line['choice'])
            <li>
                <a href="{{ $line['url'] }}">{{ $line['title'] }}</a>
                <p class="ix-yd-work__p">
                    @if ($choice->until)
                        Moved to {{ $choice->until->format('j M') }}.
                    @else
                        {{ $choice->isForTeam() ? 'Not for the business' : 'Not for you' }}{{ $choice->isForTeam() && $choice->chooser ? ', said '.$choice->chooser->name : '' }}: {{ $choice->reason }}
                    @endif
                </p>
                @if (! $choice->isForTeam() || $manages)
                    <form method="POST" action="{{ route('business.work.back', [$team, $choice->id]) }}">
                        @csrf
                        <button type="submit" class="ix-yd-work__b">Bring back<span class="sr-only">: {{ $line['title'] }}</span></button>
                    </form>
                @endif
            </li>
        @endforeach
    </ol>
</details>
