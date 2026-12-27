{{-- The gig's track (R-76 signature): where the money is, as numbered legs in the yard's stencil numerals. A finished leg is ticked. --}}
@php
    $cancelled = $gig->status === 'cancelled';
    $steps = [
        ['Posted', 'The business described the work and the pay.', true],
        ['Someone chosen', 'The business picked who does it.', $gig->chosen_at !== null],
        ['Payment held', 'The business paid. The money waits with InfoDot\'s payment partner.', $gig->paid_at !== null && ! ($cancelled && $gig->refund_cents > 0 && $gig->delivered_at === null)],
        ['Work handed in', 'The business has '.config('gigs.auto_release_days').' days to accept it or ask for changes.', $gig->delivered_at !== null],
        ['Accepted', $gig->completed_how === 'automatic' ? 'Paid automatically: the business did not answer in time.' : ($gig->completed_how === 'dispute' ? 'Decided by a moderator.' : 'The business accepted the work.'), $gig->completed_at !== null],
        ['Paid out', 'The money reached the earner\'s bank account.', $gig->released_at !== null],
    ];
    $doneCount = count(array_filter($steps, fn ($s) => $s[2]));
@endphp
<div class="ix-gigtrack">
    <h2 class="ix-gigtrack__h" id="track-h">Where the money is</h2>
    <p class="ix-gigtrack__say">{{ $cancelled ? ($gig->refund_cents > 0 ? 'Cancelled. '.\App\Models\Gig::money($gig->refund_cents).' '.($gig->refunded_at ? 'went back' : 'is going back').' to the business.' : 'Cancelled before anyone paid.') : 'Nobody is paid until the work is accepted.' }}</p>
    <p class="ix-gigtrack__count"><b>{{ $doneCount }}</b> of {{ count($steps) }} steps done</p>
    <ol class="ix-legs ix-gigtrack__legs">
        @foreach ($steps as [$name, $what, $done])
            <li @class(['ix-leg', 'is-done' => $done])>
                <span class="ix-leg__no" aria-hidden="true"><span class="ix-leg__n">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span class="material-symbols-rounded">check</span></span>
                <div class="ix-leg__body">
                    <h3 class="ix-leg__t">{{ $name }}@if ($done)<span class="ix-sr"> (done)</span>@endif</h3>
                    <p class="ix-leg__line">{{ $what }}</p>
                </div>
            </li>
        @endforeach
    </ol>
</div>
<p class="ix-hint">InfoDot never asks you to pay anyone directly. If someone does, report it.</p>
