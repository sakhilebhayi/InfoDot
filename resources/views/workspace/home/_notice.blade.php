{{-- Said once: the page is new, or the business has reached a new stage. Answering it puts it away. --}}
<section class="ix-hs-told" aria-label="About this page" data-home-notice="{{ $home['notice'] }}">
    <p>
        @if ($home['notice'] === 'new')
            Your homepage now follows where the business is, starting with “{{ \App\Services\Workspace\HomeStage::VIEWS[$home['view']] }}”. The office you had before is still here.
        @elseif ($home['chosen'])
            The business has reached “{{ \App\Services\Workspace\HomeStage::VIEWS[$home['stage']] }}”. You chose to keep the page you have.
        @else
            The business has moved on, so your homepage has too: “{{ \App\Services\Workspace\HomeStage::VIEWS[$home['stage']] }}”.
        @endif
    </p>
    <div>
        <form method="POST" action="{{ route('business.home.told', $team) }}">
            @csrf
            <button type="submit" class="ix-btn ix-btn--primary">Got it</button>
        </form>
        <form method="POST" action="{{ route('business.home.view', $team) }}">
            @csrf
            <button type="submit" name="view" class="ix-btn ix-btn--ghost" value="{{ $home['notice'] === 'new' ? 'office' : ($home['chosen'] ? 'follow' : $home['before']) }}">{{ $home['notice'] === 'new' ? 'Keep the whole office' : ($home['chosen'] ? 'Show me the new page' : 'Go back to the earlier page') }}</button>
        </form>
    </div>
</section>
