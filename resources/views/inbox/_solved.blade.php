{{-- Business Operating System R7, behind its switch: the business says it is resolved, and the customer says whether it is. --}}
@if ($asks)
    <section class="ix-biz__card" aria-labelledby="solved-h">
        <h2 id="solved-h">Did this solve it?</h2>
        <p class="ix-trust__line">{{ $enquiry->team->name }} marked your request as resolved.</p>
        <form method="post" class="ix-vgap" action="{{ route('inbox.solved', $enquiry) }}">
            @csrf
            <input type="hidden" name="solved" value="1">
            <button type="submit" class="ix-btn ix-btn--primary">Yes, it is solved</button>
        </form>
        <details class="ix-vgap" @if ($errors->has('still') || old('still') !== null) open @endif><summary class="ix-btn">Not yet</summary>
            <form method="post" action="{{ route('inbox.solved', $enquiry) }}" class="ix-form ix-vgap">
                @csrf
                <input type="hidden" name="solved" value="0">
                <div class="ix-field">
                    <label class="ix-label" for="still">What is still wrong?</label>
                    <textarea class="ix-textarea" id="still" name="still" rows="3" minlength="2" maxlength="{{ config('enquiries.max_length') }}" required aria-describedby="still-h">{{ old('still') }}</textarea>
                    <p class="ix-hint" id="still-h">This is sent to {{ $enquiry->team->name }} as your next message, and the request opens again.</p>
                </div>
                <button type="submit" class="ix-btn ix-btn--primary">Send</button>
            </form>
        </details>
    </section>
@elseif ($solved)
    <p class="ix-conv__closed" role="note"><span class="material-symbols-rounded" aria-hidden="true">check_circle</span><span>You said this is solved. If something is still wrong, write below and the request opens again.</span></p>
@endif
