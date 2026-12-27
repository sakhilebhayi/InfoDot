{{-- The owner and administrators choose what everyone who manages the business sees first. On the stage pages and on the office alike. --}}
@if ($manages)
    <details>
        <summary>Choose another homepage</summary>
        <form method="POST" action="{{ route('business.home.view', $team) }}">
            @csrf
            <fieldset>
                <legend>What everyone who manages {{ $team->name }} sees first</legend>
                <label><input type="radio" name="view" value="follow" @checked(! $home['chosen'])> Follow the business. Now: {{ \Illuminate\Support\Str::lcfirst(\App\Services\Workspace\HomeStage::VIEWS[$home['stage']]) }}</label>
                @foreach (\App\Services\Workspace\HomeStage::VIEWS as $key => $label)
                    <label><input type="radio" name="view" value="{{ $key }}" @checked($home['chosen'] && $home['view'] === $key)> {{ $label }}</label>
                @endforeach
            </fieldset>
            <button type="submit" class="ix-btn ix-btn--primary">Use this one</button>
        </form>
    </details>
@endif
