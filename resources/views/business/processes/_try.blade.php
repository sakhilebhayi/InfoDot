{{-- Customer acquisition C3: what the business meant to do with this way of finding customers, and what came of it. Counts only, no score and
     no percentage. $trying is App\Services\Journey\CustomerTries::card(). --}}
@php
    $try = $trying['try'];
    $rand = fn (int $n): string => \App\Services\Enquiries\SalesPipeline::rand($n);
    $figures = array_filter(\App\Models\CustomerTry::FIGURES, fn (string $key): bool => $try?->{$key} !== null, ARRAY_FILTER_USE_KEY);
    $show = fn (string $key): string => match ($key) { 'spent' => $rand($try->spent), 'hours' => rtrim(rtrim(number_format($try->hours, 1, '.', ' '), '0'), '.'), default => number_format($try->{$key}, 0, '.', ' ') };
    $counted = $try?->counted_at !== null;
    // What the sales list knows fills an empty form; a figure someone gave is never replaced.
    $fill = fn (string $key) => $counted ? $try->{$key} : (($trying['fromSales'][$key] ?? 0) ?: null);
    $planErrors = $errors->hasAny(['who', 'target', 'until', 'budget', 'changing']);
    $figureErrors = $errors->hasAny([...array_keys(\App\Models\CustomerTry::FIGURES), 'revenue']);
@endphp
<section class="ix-panel fc-try" id="customer-try" aria-labelledby="customer-try-h">
    <div class="ix-panel__head"><h2 id="customer-try-h">{{ $run->isOpen() ? 'What you are trying' : 'What it brought in' }}</h2></div>
    <div class="ix-panel__body">
        @if ($try?->hasPlan())
            <p>
                @unless ($run->isOpen())<strong>The plan.</strong>@endunless
                @if ($try->who)For {{ $try->who }}.@endif
                @if ($try->target)Reach {{ number_format($try->target, 0, '.', ' ') }} {{ Str::plural('person', $try->target) }}{{ $try->until ? ' by '.$try->until->format('j F Y') : '' }}.@elseif ($try->until)Until {{ $try->until->format('j F Y') }}.@endif
                @if ($try->budget !== null)Spend {{ $try->budget === 0 ? 'nothing' : 'up to '.$rand($try->budget) }}.@endif
            </p>
            @if ($try->changing)<p>Different this time: {{ $try->changing }}</p>@endif
        @elseif ($run->isOpen() && $trying['mayPlan'])
            <p>Write down what you mean to do, so you can tell later whether it was worth it.</p>
        @endif

        @if ($figures !== [] || ($trying['owner'] && $try?->revenue !== null))
            <dl class="fc-try__figures" aria-label="{{ $run->isOpen() ? 'So far' : 'What came of it' }}">
                @foreach ($figures as $key => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $show($key) }}</dd></div>
                @endforeach
                @if ($trying['owner'] && $try?->revenue !== null)
                    <div><dt>What those customers paid</dt><dd>{{ $rand($try->revenue) }}</dd></div>
                @endif
            </dl>
            <p class="ix-hint">{{ $run->isOpen() ? 'So far. ' : '' }}Counted{{ $try->counter ? ' by '.$try->counter->name : '' }} on {{ $try->counted_at->format('j F Y') }}.</p>
        @endif

        @if ($trying['fromSales'] && $trying['fromSales']['interested'] > 0)
            <p class="ix-hint">Your sales list has {{ $trying['fromSales']['interested'] }} {{ Str::plural('person', $trying['fromSales']['interested']) }} from this, {{ $trying['fromSales']['customers'] }} won.</p>
        @endif

        @if ($trying['mayPlan'])
            <details class="fc-try__form" @if ($planErrors || ! $try?->hasPlan()) open @endif>
                <summary @class(['ix-sr' => ! $try?->hasPlan(), 'ix-btn', 'ix-btn--sm'])>{{ $try?->hasPlan() ? 'Change the plan' : 'The plan' }}</summary>
                <form method="POST" action="{{ route('business.processes.run.try-plan', [$team, $run]) }}">
                    @csrf
                    <div class="fc-plan">@include('business.processes._try-plan', ['try' => $try])</div>
                    <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary ix-btn--sm">Save the plan</button></div>
                </form>
            </details>
        @endif

        @if ($trying['mayCount'])
            <details class="fc-try__form" @if ($figureErrors || (! $run->isOpen() && ! $counted)) open @endif>
                <summary @class(['ix-sr' => ! $run->isOpen() && ! $counted, 'ix-btn', 'ix-btn--sm'])>{{ $counted ? 'Change the figures' : ($run->isOpen() ? 'Write down what came of it so far' : 'What came of it') }}</summary>
                <form method="POST" action="{{ route('business.processes.run.try-figures', [$team, $run]) }}">
                    @csrf
                    <p class="ix-hint">Leave out what you did not count. An empty box means not counted, 0 means none.</p>
                    <div class="fc-plan">
                        @foreach (\App\Models\CustomerTry::FIGURES as $key => $label)
                            <div class="ix-field">
                                <label class="ix-label" for="try-{{ $key }}">{{ $label }}</label>
                                <input class="ix-input" id="try-{{ $key }}" name="{{ $key }}" type="number" min="0" step="{{ $key === 'hours' ? '0.5' : '1' }}" inputmode="{{ $key === 'hours' ? 'decimal' : 'numeric' }}" value="{{ old($key, $fill($key)) }}">
                                @error($key)<p class="ix-error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                        @if ($trying['owner'])
                            <div class="ix-field">
                                <label class="ix-label" for="try-revenue">What those customers paid, in rand <span class="ix-hint">optional</span></label>
                                <input class="ix-input" id="try-revenue" name="revenue" type="number" min="0" step="1" inputmode="numeric" aria-describedby="try-revenue-h" value="{{ old('revenue', $fill('revenue')) }}">
                                <p class="ix-hint" id="try-revenue-h">Only the owner and administrators see this. It is never shared.</p>
                                @error('revenue')<p class="ix-error">{{ $message }}</p>@enderror
                            </div>
                        @endif
                    </div>
                    <div class="ix-actions"><button type="submit" class="ix-btn ix-btn--primary ix-btn--sm">Save the figures</button><span class="ix-hint">Seen only in your business.</span></div>
                </form>
            </details>
        @endif

        @if ($run->isOpen() && $trying['sales'])
            <p class="ix-hint">When somebody asks about buying, <a href="{{ route('business.inbox.sales.add', $team) }}">add them to sales</a> and choose this way. They are then counted here.</p>
        @endif
    </div>
</section>
