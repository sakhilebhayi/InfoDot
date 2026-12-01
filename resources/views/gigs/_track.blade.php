{{-- The gig's track (R-76 signature): where the money is, as a numbered ledger in the yard's stencil numerals. A finished row is stamped DONE. --}}
@php($cancelled = $gig->status === 'cancelled')
@php($steps = [
    ['Posted', 'The business described the work and the pay.', true],
    ['Someone chosen', 'The business picked who does it.', $gig->chosen_at !== null],
    ['Payment held', 'The business paid. The money waits with InfoDot\'s payment partner.', $gig->paid_at !== null && ! ($cancelled && $gig->refund_cents > 0 && $gig->delivered_at === null)],
    ['Work handed in', 'The business has '.config('gigs.auto_release_days').' days to accept it or ask for changes.', $gig->delivered_at !== null],
    ['Accepted', $gig->completed_how === 'automatic' ? 'Paid automatically: the business did not answer in time.' : ($gig->completed_how === 'dispute' ? 'Decided by a moderator.' : 'The business accepted the work.'), $gig->completed_at !== null],
    ['Paid out', 'The money reached the earner\'s bank account.', $gig->released_at !== null],
])
<div class="ix-start ix-gig__track">
    <div class="ix-start__head">
        <div>
            <h2 id="track-h">Where the money is</h2>
            <p>{{ $cancelled ? ($gig->refund_cents > 0 ? 'Cancelled. '.\App\Models\Gig::money($gig->refund_cents).' '.($gig->refunded_at ? 'went back' : 'is going back').' to the business.' : 'Cancelled before anyone paid.') : 'Nobody is paid until the work is accepted.' }}</p>
        </div>
    </div>
    <ol class="ix-start__steps">
        @foreach ($steps as [$name, $what, $done])
            <li @class(['is-done' => $done])>
                <span class="ix-start__no" aria-hidden="true">{{ $loop->iteration }}</span>
                <span class="ix-start__what"><strong>{{ $name }}@if ($done)<span class="ix-sr"> (done)</span>@endif</strong><span>{{ $what }}</span></span>
                @if ($done)<span class="ix-start__done" aria-hidden="true">DONE</span>@endif
            </li>
        @endforeach
    </ol>
</div>
<p class="ix-hint">InfoDot never asks you to pay anyone directly. If someone does, report it.</p>
