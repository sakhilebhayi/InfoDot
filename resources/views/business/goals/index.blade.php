<x-app-layout :title="'Goals: '.$team->name">
    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">What {{ $team->name }} is aiming for</h1>
            <p class="ix-lede">Each goal has a target, a date and an owner, and is linked to the processes that support it. Progress is the figure you enter; every figure is kept.</p>
        </div>
        @if ($canSet)
            <div class="ix-actions">
                <a class="ix-btn ix-btn--primary" href="{{ route('business.goals.create', $team) }}"><span class="material-symbols-rounded" aria-hidden="true">add</span>New goal</a>
            </div>
        @endif
    </div>

    @if ($open->isEmpty() && $closed->isEmpty())
        <div class="ix-empty ix-vgap">
            <h2>No goals yet</h2>
            @if ($canSet)
                <p>Choose a goal such as increasing monthly sales or getting paid faster, set where you are today and where you want to be, and link the processes that help.</p>
                <p class="ix-actions"><a class="ix-btn ix-btn--primary" href="{{ route('business.goals.create', $team) }}">Set the first goal</a></p>
            @else
                <p>When the owner or an administrator sets a goal, it appears here with its progress.</p>
            @endif
        </div>
    @else
        <section class="ix-vgap" aria-labelledby="open-h">
            <h2 class="ix-procsec" id="open-h">Open <span class="ix-count">{{ $open->count() }}</span></h2>
            @if ($open->isEmpty())
                <p class="ix-hint">No open goals.</p>
            @else
                @include('business.goals._table', ['goals' => $open])
            @endif
        </section>
        @if ($closed->isNotEmpty())
            <section class="ix-vgap" aria-labelledby="closed-h">
                <h2 class="ix-procsec" id="closed-h">Closed <span class="ix-count">{{ $closed->count() }}</span></h2>
                @include('business.goals._table', ['goals' => $closed])
            </section>
        @endif
    @endif
</x-app-layout>
