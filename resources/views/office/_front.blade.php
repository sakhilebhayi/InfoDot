{{-- Digital office: InfoDot's own front desk in the Customers room. Appointments and steps due today, and customers waiting for a reply. --}}
<article class="ix-desk ix-desk--front" aria-labelledby="desk-front" data-office-card="infodot" data-workspace-today>
    <header class="ix-desk__head">
        @include('office._logo', ['logo' => null, 'class' => 'ix-desk__logo'])
        <div class="ix-desk__id">
            <h3 id="desk-front"><a href="{{ route('business.inbox', $team) }}">Front desk</a></h3>
            <p>Appointments, enquiries and steps due, in InfoDot</p>
        </div>
    </header>
    <dl class="ix-desk__figs">
        <div @class(['ix-desk__fig', 'is-attention' => collect($today)->contains('urgent', true)])><dt>Today's work</dt><dd><span class="ix-desk__num">{{ count($today) }}</span></dd></div>
        <div @class(['ix-desk__fig', 'is-warning' => $customers['total'] > 0])><dt><a href="{{ route('business.inbox', $team) }}">Customers waiting</a></dt><dd><span class="ix-desk__num">{{ $customers['total'] }}</span></dd></div>
        <div class="ix-desk__fig" data-workspace-booked><dt><a href="{{ route('business.appointments.upcoming', $team) }}">Booked this week</a></dt><dd><span class="ix-desk__num">{{ $booked['count'] }}</span></dd></div>
    </dl>
    @if ($today === [])
        <p class="ix-desk__none">Nothing is due today or tomorrow. Appointments, customer follow-ups and steps given to you show here when they are due.</p>
    @else
        <ol class="ix-desk__items">
            @foreach ($today as $item)
                <li data-today-kind="{{ $item['kind'] }}" @class(['is-urgent' => $item['urgent']])>
                    <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                    <span class="ix-desk__why">{{ $item['why'] }}</span>
                </li>
            @endforeach
        </ol>
    @endif
    @if ($booked['next'])
        <p class="ix-desk__none">Next booking: <a href="{{ $booked['next']['url'] }}">{{ $booked['next']['title'] }}</a>, {{ $booked['next']['when'] }}.</p>
    @endif
    <div data-workspace-customers>
        @if ($customers['items'] === [])
            <p class="ix-desk__none">No customer is waiting for a reply.</p>
        @else
            <ol class="ix-desk__items">
                @foreach ($customers['items'] as $item)
                    <li>
                        <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                        <span class="ix-desk__why">{{ $item['why'] }}</span>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
    <footer class="ix-desk__foot"><a href="{{ route('business.inbox', $team) }}">Open enquiries and bookings</a></footer>
</article>
