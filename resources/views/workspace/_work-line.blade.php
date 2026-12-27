{{-- One line of the list of work: what it is, why it is here, and what the person can do with it. --}}
<li data-work-line="{{ $line['key'] }}" data-next-kind="{{ $line['kind'] }}">
    <a href="{{ $line['url'] }}">{{ $line['title'] }}</a>
    <p class="ix-yd-work__p">{{ $line['why'] }}</p>
    @if (isset($line['stopped']) && ($inContinue ?? false))
        <p class="ix-yd-work__p">{{ $line['stopped'] }}</p>
    @endif
    @isset($line['back'])
        <p class="ix-yd-work__p ix-yd-work__p--back">{{ $line['back'] }}</p>
    @endisset
    @include('workspace._work-acts')
</li>
