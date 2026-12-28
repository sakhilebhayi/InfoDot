{{-- The ways of finding customers in the order that suits the answers, each with its reason (customer acquisition C2). Never a score: InfoDot
     has no figures yet for how well a way works. --}}
@php
    $lists = [
        'start' => ['Start with one of these', 'One is enough. Give it a few weeks before you judge it.'],
        'fits' => ['These fit too', 'Keep them for when you want a second way, or the first one does not work.'],
        'later' => ['Later', 'Something else comes first.'],
        'unlikely' => ['Less likely to suit you', 'You can still open them. You know your business better than a list does.'],
        'aside' => ['Set aside by your business', 'These are not suggested to anyone in '.($team?->name ?? 'your business').'.'],
    ];
@endphp
@foreach ($lists as $key => [$title, $about])
    @continue($order[$key] === [])
    <section class="pl-stage fc-order fc-order--{{ $key }}" aria-labelledby="order-{{ $key }}">
        <h2 id="order-{{ $key }}">{{ $title }}</h2>
        <p>{{ $about }}</p>
        <ul class="pl-list" role="list">
            @foreach ($order[$key] as $way)
                <li>
                    <div>
                        <a class="pl-list__title" href="{{ $open($way['template']) }}">{{ $way['template']->title }}</a>
                        <p>{{ $way['reason'] }}</p>
                    </div>
                    <div class="fc-takes">
                        <p>{{ $way['cost'] }}@if ($way['first'])<strong>{{ $way['first'] }}</strong>@endif</p>
                        @if ($canSetAside && ! $asked)
                            <form method="POST" action="{{ route($key === 'aside' ? 'business.customer-methods.bring-back' : 'business.customer-methods.set-aside', [$team, $way['template']->slug]) }}">
                                @csrf
                                <button type="submit" class="fc-aside">{{ $key === 'aside' ? 'Bring back' : 'Not for us' }}<span class="sr-only">: {{ $way['template']->title }}</span></button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endforeach
