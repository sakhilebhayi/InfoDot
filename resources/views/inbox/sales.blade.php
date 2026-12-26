{{-- Business Operating System R7, behind its switch: possible sales by stage. A plain list, so it works on a phone and with a keyboard. --}}
@php
    $E = \App\Models\Enquiry::class;
    $P = \App\Services\Enquiries\SalesPipeline::class;
    $stage = $f['stage'] ?? null;
    $who = $f['who'] ?? null;
    $open = collect($E::SALE_OPEN)->sum(fn ($s) => $totals[$s]['count']);
    $see = fn (?string $s) => route('business.inbox.sales', array_filter(['team' => $team, 'stage' => $s, 'who' => $who]));
@endphp
<x-app-layout :title="$team->name.' sales'">
    <header class="ix-inhead">
        <div>
            <h1 class="ix-h1">{{ $team->name }} sales</h1>
            <p class="ix-lede">
                Possible sales from your inbox and the people you added by hand.
                {{ $manager ? 'You see all of them; members see only their own.' : 'You see the ones that are yours. The owner and administrators see all of them.' }}
            </p>
        </div>
        <div class="ix-inhead__go">
            <a href="{{ route('business.inbox', $team) }}" class="ix-btn">Inbox</a>
            <a href="{{ route('business.inbox.sales.add', $team) }}" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">person_add</span>Add someone</a>
        </div>
    </header>

    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<div class="ix-error" role="alert"><p>{{ $errors->first() }}</p></div>@endif

    <dl class="ix-inboxstats ix-inboxstats--pairs" aria-label="Sales by stage">
        @foreach ($E::SALE_STAGES as $key => $label)
            @php($t = $totals[$key])
            <div>
                <dt>{{ $label }}{{ in_array($key, $E::SALE_OPEN, true) ? '' : ', last 90 days' }}</dt>
                <dd>{{ $t['count'] }}</dd>
                @if ($t['count'] > 0)<dd class="ix-hint">{{ $t['valued'] === 0 ? 'No values yet' : $P::rand($t['value']).($t['valued'] < $t['count'] ? ', from the '.$t['valued'].' with a value' : '') }}</dd>@endif
            </div>
        @endforeach
    </dl>

    <section class="ix-inbox" aria-labelledby="sales-h">
        <div class="ix-inbox__bar">
            <h2 id="sales-h" class="ix-inbox__h2">{{ $stage === null ? 'Open sales' : $E::SALE_STAGES[$stage] }}</h2>
            <form method="get" class="ix-inbox__filters" aria-label="Filter sales">
                <label class="ix-dir__filter"><span>Stage</span>
                    <select class="ix-select" name="stage">
                        <option value="">All open</option>
                        @foreach ($E::SALE_STAGES as $key => $label)<option value="{{ $key }}" @selected($stage === $key)>{{ $label }}</option>@endforeach
                    </select>
                </label>
                @if ($manager)
                    <label class="ix-dir__filter"><span>Who has it</span>
                        <select class="ix-select" name="who">
                            <option value="">Anyone</option>
                            <option value="mine" @selected($who === 'mine')>Me</option>
                            <option value="unassigned" @selected($who === 'unassigned')>Nobody yet</option>
                        </select>
                    </label>
                @endif
                <button type="submit" class="ix-btn">Show</button>
            </form>
        </div>

        @if ($page !== null)
            @if ($page->isEmpty())
                <div class="ix-inbox__empty">
                    <h3>Nothing in {{ $E::SALE_STAGES[$stage] }}</h3>
                    <p>{{ $who ? 'Nothing here for the person you chose.' : 'A sale comes here when you change its stage on its own page.' }}</p>
                    <a href="{{ route('business.inbox.sales', $team) }}" class="ix-btn">Show open sales</a>
                </div>
            @else
                <ul class="ix-inbox__rows" role="list">@foreach ($page as $e)@include('inbox._sale-row')@endforeach</ul>
            @endif
        @elseif ($open === 0)
            <div class="ix-inbox__empty">
                <h3>No open sales</h3>
                <p>{{ $who ? 'Nothing here for the person you chose.' : 'A new enquiry about a quote, a product or a service comes here by itself. For an earlier one, open it and choose Add to sales. Someone who called or came in can be added by hand.' }}</p>
                <a href="{{ route('business.inbox.sales.add', $team) }}" class="ix-btn">Add someone</a>
            </div>
        @else
            @foreach ($groups as $key => $rows)
                <section class="ix-salegroup" aria-labelledby="stage-{{ $key }}">
                    <h3 id="stage-{{ $key }}" class="ix-salegroup__h">{{ $E::SALE_STAGES[$key] }} <span class="ix-inbox__count">{{ $totals[$key]['count'] }}</span></h3>
                    @if ($rows->isEmpty())
                        <p class="ix-salegroup__none">Nothing in this stage.</p>
                    @else
                        <ul class="ix-inbox__rows" role="list">@foreach ($rows as $e)@include('inbox._sale-row')@endforeach</ul>
                        @if ($totals[$key]['count'] > $rows->count())<p class="ix-salegroup__none"><a href="{{ $see($key) }}">Show all {{ $totals[$key]['count'] }} in {{ $E::SALE_STAGES[$key] }}</a></p>@endif
                    @endif
                </section>
            @endforeach
        @endif
    </section>
    @if ($page !== null)@include('partials.pager', ['pager' => $page, 'label' => 'Sales'])@endif
</x-app-layout>
