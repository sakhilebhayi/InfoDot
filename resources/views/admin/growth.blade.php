<x-app-layout title="Growth Centre">
    <nav class="ix-mod__tabs" aria-label="Growth Centre views">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('admin.growth', ['tab' => $key, 'from' => $from, 'to' => $to]) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">Growth Centre</h1>
            <p class="ix-lede">Every figure is counted from records InfoDot keeps. Where InfoDot cannot know a figure yet, it says so.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="ix-note" role="status"><p>{{ session('status') }}</p></div>
    @endif

    @if (in_array($tab, ['overview', 'funnel', 'channels'], true))
        <form method="GET" class="ix-filters" aria-label="Date range">
            <label>From <input class="ix-input" type="date" name="from" value="{{ $from }}"></label>
            <label>To <input class="ix-input" type="date" name="to" value="{{ $to }}"></label>
            <button class="ix-btn ix-btn--ghost">Apply</button>
        </form>
    @endif

    @if ($tab === 'overview')
        @include('admin.growth._overview')
    @elseif ($tab === 'funnel')
        @include('admin.growth._funnel')
    @elseif ($tab === 'channels')
        @include('admin.growth._channels')
    @elseif ($tab === 'geography')
        @include('admin.growth._geography')
    @elseif ($tab === 'platforms')
        @include('admin.growth._platforms')
    @elseif ($tab === 'emails')
        @include('admin.growth._emails')
    @elseif ($tab === 'referrals')
        @include('admin.growth._referrals')
    @elseif ($tab === 'pilot')
        @include('admin.growth._pilot')
    @elseif ($tab === 'digest')
        @include('admin.growth._digest')
    @else
        @include('admin.growth._targets')
    @endif
</x-app-layout>
