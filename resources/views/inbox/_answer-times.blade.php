{{-- Business Operating System R7, behind its switch: how long the business gives itself to answer a support request. Owner and administrators. --}}
@php($set = collect(\App\Models\Enquiry::PRIORITIES)->filter(fn ($label, $key) => $times->getAttribute($key) !== null))
<details class="ix-disclose ix-vgap" @if ($errors->hasAny(['high', 'normal', 'low'])) open @endif>
    <summary>Answer times for support requests{{ $set->isEmpty() ? ' (not set)' : '' }}</summary>
    <form method="post" action="{{ route('business.inbox.answer-times', $team) }}" class="ix-form">
        @csrf
        <p class="ix-hint" id="times-h">Choose how soon you want to answer someone who needs help with something they bought. A request you have not answered by then is listed as late. Customers do not see these times.</p>
        <div class="ix-inbox__filters">
            @foreach (\App\Models\Enquiry::PRIORITIES as $key => $label)
                <label class="ix-dir__filter"><span>{{ $label }} priority</span>
                    <select class="ix-select" name="{{ $key }}" aria-describedby="times-h">
                        <option value="">No time</option>
                        @foreach (\App\Models\EnquiryAnswerTimes::CHOICES as $hours => $words)<option value="{{ $hours }}" @selected((int) old($key, $times->getAttribute($key)) === $hours)>{{ $words }}</option>@endforeach
                    </select>
                </label>
            @endforeach
        </div>
        <div class="ix-field">
            <label class="ix-choice__chk"><input type="checkbox" name="weekends" value="1" aria-describedby="weekends-h" @checked($times->weekends)> Count Saturdays and Sundays</label>
            <p class="ix-hint" id="weekends-h">Nights and public holidays always count.</p>
        </div>
        <p><button type="submit" class="ix-btn">Save answer times</button></p>
    </form>
</details>
