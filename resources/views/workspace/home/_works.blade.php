{{-- How the business works, asked once and changed any time. It only decides the shape of the panel above it. --}}
@if ($manages)
    @php($asked = $home['works'] === null)
    @if ($asked)
        <div class="ix-hs-ask" data-home-ask>
            <h3>How does {{ $team->name }} work?</h3>
            <p>Choose the closest one, and this part of the page will fit it.</p>
    @else
        <details class="ix-hs-ask">
            <summary>{{ \App\Services\Workspace\HomeStage::WAYS[$home['works']]['label'] ?? 'How the business works' }}. Change this</summary>
    @endif
            <form method="POST" action="{{ route('business.home.works', $team) }}">
                @csrf
                @foreach (\App\Services\Workspace\HomeStage::WAYS as $key => $way)
                    <button type="submit" name="works" value="{{ $key }}" @if ($home['works'] === $key) aria-pressed="true" @endif><b>{{ $way['label'] }}</b><span>{{ $way['eg'] }}</span></button>
                @endforeach
            </form>
    @if ($asked)
        </div>
    @else
        </details>
    @endif
@endif
