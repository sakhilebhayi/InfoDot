{{--
    Business navigation N4: the one list of work, while its switch is on. Three lines show first and the rest open on request; what was set
    aside can be brought back. $work is WorkList's answer for this business and person.
--}}
@php
    $shown = \App\Services\Journey\WorkList::SHOWN;
    $first = $work['lines']->take($shown);
    $rest = $work['lines']->skip($shown);
@endphp
<div class="ix-yd-grow__list ix-yd-work" id="work" data-work>
    <h3>Your next steps</h3>
    @if ($errors->hasAny(['until', 'reason', 'choice', 'item']))
        <p class="ix-yd-work__p ix-yd-work__p--back" role="alert">{{ $errors->first() }}</p>
    @endif
    @if ($first->isEmpty())
        <p class="ix-yd-work__p">{{ ($continue ?? null) ? 'Nothing else needs you right now.' : 'Nothing needs you right now.' }}</p>
    @else
        <ol>@foreach ($first as $line) @include('workspace._work-line', ['line' => $line]) @endforeach</ol>
    @endif
    @if ($rest->isNotEmpty())
        <details class="ix-yd-work__more">
            <summary>Show {{ $rest->count() }} more</summary>
            <ol>@foreach ($rest as $line) @include('workspace._work-line', ['line' => $line]) @endforeach</ol>
        </details>
    @endif
    @if ($work['aside']->isNotEmpty())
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
    @endif
</div>
