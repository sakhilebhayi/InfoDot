@php
    $money = fn (int $c) => \App\Models\Gig::money($c);
    $canApply = $gig->status === 'open' && ! $manages && ! ($mine && $mine->status === 'pending');
@endphp
<x-app-layout :title="$gig->title">
    <header class="ix-yard ix-yard--pack ix-yard--gig">
        <div class="ix-yard__say">
            <p class="ix-yard__back"><a href="{{ route('gigs.index') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All open gigs</a></p>
            <h1 class="ix-yard__h">{{ $gig->title }}</h1>
            <p class="ix-lede">Posted by <b>{{ $gig->team->name }}</b>, a verified business. @include('gigs._status')</p>
        </div>
        <div class="ix-yard__go">
            @if ($canApply)
                @guest
                    <a class="ix-btn ix-btn--primary" href="{{ route('login') }}"><span class="material-symbols-rounded" aria-hidden="true">person</span>Sign in to apply</a>
                @else
                    <a class="ix-btn ix-btn--primary" href="#apply"><span class="material-symbols-rounded" aria-hidden="true">arrow_downward</span>{{ $whyNotEarner ? 'See what you need to apply' : 'Apply for this gig' }}</a>
                @endguest
            @endif
            <a class="ix-btn" href="#track"><span class="material-symbols-rounded" aria-hidden="true">payments</span>See where the money is</a>
        </div>
    </header>
    <dl class="ix-packfacts">
        <div><dt>Pays</dt><dd><b>{{ $money($gig->price_cents) }}</b> in full</dd></div>
        <div><dt>Kind of work</dt><dd>{{ trim(explode(':', $gig->categoryWords())[0]) }}</dd></div>
        <div><dt>Due</dt><dd><time datetime="{{ $gig->due_on->toDateString() }}">{{ $gig->due_on->format('j M Y') }}</time></dd></div>
        <div><dt>Payment</dt><dd>Held until the work is accepted</dd></div>
    </dl>

    @if (session('status'))<p class="ix-alert" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="ix-error" role="alert">{{ $errors->first() }}</p>@endif

    <div class="ix-detail ix-gigpage">
        <div class="ix-detail__main">
            <section class="ix-chap" aria-labelledby="brief-h">
                <h2 class="ix-chap__h" id="brief-h"><span class="material-symbols-rounded" aria-hidden="true">description</span>The work</h2>
                <p class="ix-gig__brief">{{ $gig->brief }}</p>
                <p class="ix-gig__pay"><b>{{ $money($gig->price_cents) }}</b> is paid to the person who does it, in full.</p>
            </section>

            {{-- ----------------------------------------------------------------- the earner's side --}}
            @if ($gig->status === 'open' && ! $manages)
                <section class="ix-gig__act" id="apply" aria-labelledby="apply-h">
                    <h2 class="ix-h2" id="apply-h">Apply</h2>
                    @if ($mine && $mine->status === 'pending')
                        <p>You applied. The business will choose someone; you will be told either way.</p>
                        <form method="post" action="{{ route('gigs.withdraw', $gig) }}">@csrf<button class="ix-btn ix-btn--ghost ix-btn--sm" type="submit">Withdraw my application</button></form>
                    @elseif (! auth()->check())
                        <p><a class="ix-btn ix-btn--primary" href="{{ route('login') }}">Sign in to apply</a></p>
                    @elseif ($whyNotEarner)
                        <p>{{ $whyNotEarner }}</p>
                        <p><a class="ix-btn ix-btn--primary" href="{{ route('gigs.earner') }}">Get set up to earn</a></p>
                    @else
                        <form class="ix-form" method="post" action="{{ route('gigs.apply', $gig) }}">
                            @csrf
                            <div class="ix-field">
                                <label class="ix-label" for="pitch">Why you can do this</label>
                                <textarea class="ix-textarea" id="pitch" name="pitch" rows="4" maxlength="600" required>{{ old('pitch') }}</textarea>
                                <p class="ix-hint">Two or three sentences: what you will deliver and anything similar you have done. Do not share your phone number or bank details here.</p>
                            </div>
                            <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Send application</button></div>
                        </form>
                    @endif
                </section>
            @endif

            @if ($isEarner)
                <section class="ix-gig__act" aria-labelledby="work-h">
                    <h2 class="ix-h2" id="work-h">Your work</h2>
                    @if ($gig->status === 'awaiting_payment')
                        <p>You were chosen. Do not start yet: the work starts once the business's payment is held, and you will be told.</p>
                    @elseif ($gig->status === 'in_progress')
                        @if ($gig->change_request)
                            <p class="ix-alert" role="note"><b>Changes asked for:</b> {{ $gig->change_request }}</p>
                        @endif
                        @if (! $canBePaid)
                            <p>Before you hand in the work, <a href="{{ route('gigs.payout') }}">add the bank account you are paid into</a>.</p>
                        @else
                            <form class="ix-form" method="post" action="{{ route('gigs.deliver', $gig) }}">
                                @csrf
                                <div class="ix-field">
                                    <label class="ix-label" for="note">What you are handing in</label>
                                    <textarea class="ix-textarea" id="note" name="note" rows="4" maxlength="3000" required>{{ old('note') }}</textarea>
                                </div>
                                <div class="ix-field">
                                    <label class="ix-label" for="link">Link to the work (optional)</label>
                                    <input class="ix-input" id="link" name="link" type="url" maxlength="500" placeholder="https://" value="{{ old('link') }}">
                                    <p class="ix-hint">A shared folder or document the business can open.</p>
                                </div>
                                <div class="ix-actions"><button class="ix-btn ix-btn--primary" type="submit">Hand in the work</button></div>
                            </form>
                        @endif
                    @elseif ($gig->status === 'delivered')
                        <p>Handed in. If {{ $gig->team->name }} does not answer by {{ $gig->auto_release_at?->format('j M Y, H:i') }}, you are paid automatically.</p>
                    @elseif ($gig->status === 'completed')
                        <p>{{ $gig->released_at ? $money($gig->release_cents).' was paid into your account ending '.(auth()->user() ? (app(\App\Services\Gigs\GigBoard::class)->earnerProfile(auth()->user())?->payout_last4 ?? '') : '').'.' : $money($gig->release_cents).' is on its way to your bank account.' }}</p>
                    @endif

                    @if ($gig->status === 'in_progress' || ($gig->status === 'awaiting_payment' && $gig->chosen_at?->lt(now()->subHours(config('gigs.payment_window_hours')))))
                        <form method="post" action="{{ route('gigs.step-away', $gig) }}" data-confirm="Step away from this gig? Any payment held goes back to the business." data-confirm-label="Step away">@csrf<button class="ix-btn ix-btn--ghost ix-btn--sm" type="submit">Step away from this gig</button></form>
                    @endif
                    @if ($gig->status === 'in_progress' && $gig->change_requests > 0)
                        @include('gigs._dispute-form', ['who' => 'earner'])
                    @endif
                </section>
            @endif

            {{-- ----------------------------------------------------------------- the business's side --}}
            @if ($manages)
                <section class="ix-gig__act" aria-labelledby="biz-h">
                    <h2 class="ix-h2" id="biz-h">{{ $gig->status === 'open' ? 'Applications' : 'This gig' }}</h2>

                    @if ($gig->status === 'open')
                        @if (! $paymentsReady)
                            <p class="ix-alert" role="note">Gig payments are not connected yet, so nobody can be chosen until they are. Applications still come in.</p>
                        @endif
                        @forelse ($applications as $application)
                            @php($record = $records($application->user))
                            <article class="ix-gig__applicant">
                                <h3>{{ $application->user->name }}</h3>
                                <p class="ix-hint">{{ $record['completed'] === 0 ? 'No completed gigs yet.' : $record['completed'].' completed '.($record['completed'] === 1 ? 'gig' : 'gigs').($record['average'] !== null ? ', rated '.$record['average'].' out of 5 by '.$record['ratings'].' '.($record['ratings'] === 1 ? 'business' : 'businesses') : '').'.' }}</p>
                                <p>{{ $application->pitch }}</p>
                                <div class="ix-actions">
                                    @unless ($canCommit)<p class="ix-hint">Only the owner of the company chooses and pays. Ask them to choose this person.</p>@endunless
                                    @if ($canCommit)<form method="post" action="{{ route('gigs.choose', [$gig, $application->id]) }}" data-confirm="Choose {{ $application->user->name }}? You will pay {{ $money($gig->totalCents()) }} ({{ $money($gig->price_cents) }} for the work and {{ $money($gig->fee_cents) }} InfoDot fee). It is held until you accept the work." data-confirm-label="Choose and pay">@csrf<button class="ix-btn ix-btn--primary ix-btn--sm" type="submit" @disabled(! $paymentsReady)>Choose and pay</button></form>@endif
                                    <form method="post" action="{{ route('gigs.block', $gig) }}" data-confirm="Block {{ $application->user->name }}? They will not see your business's gigs again." data-confirm-label="Block">@csrf<input type="hidden" name="user" value="{{ $application->user_id }}"><button class="ix-btn ix-btn--ghost ix-btn--sm" type="submit">Block</button></form>
                                </div>
                            </article>
                        @empty
                            <p>No applications yet. You will be told when someone applies.</p>
                        @endforelse
                    @elseif ($gig->status === 'awaiting_payment')
                        <p>You chose {{ $gig->earner?->name }}. They start once your payment of {{ $money($gig->totalCents()) }} is held.</p>
                        @if ($canCommit)<form method="post" action="{{ route('gigs.pay', $gig) }}">@csrf<button class="ix-btn ix-btn--primary" type="submit">Pay {{ $money($gig->totalCents()) }}</button></form>@else<p class="ix-hint">Only the owner of the company pays. Ask them to pay for this gig.</p>@endif
                    @elseif ($gig->status === 'in_progress')
                        <p>{{ $gig->earner?->name }} is working on it. Your payment is held until you accept the work.</p>
                    @elseif ($gig->status === 'delivered')
                        <div class="ix-gig__delivery">
                            <p><b>Handed in:</b> {{ $gig->delivery_note }}</p>
                            @if ($gig->delivery_link)<p><a href="{{ $gig->delivery_link }}" rel="noopener noreferrer nofollow" target="_blank">Open the work</a></p>@endif
                        </div>
                        <p class="ix-hint">If you do nothing, {{ $gig->earner?->name }} is paid automatically on {{ $gig->auto_release_at?->format('j M Y, H:i') }}.</p>
                        <form method="post" action="{{ route('gigs.accept', $gig) }}" data-confirm="Accept the work? {{ $money($gig->price_cents) }} is paid to {{ $gig->earner?->name }}." data-confirm-label="Accept and pay">@csrf<button class="ix-btn ix-btn--primary" type="submit">Accept the work</button></form>
                        @if ($gig->change_requests < config('gigs.max_change_requests'))
                            <form class="ix-form" method="post" action="{{ route('gigs.changes', $gig) }}">
                                @csrf
                                <div class="ix-field">
                                    <label class="ix-label" for="changes">Ask for changes ({{ config('gigs.max_change_requests') - $gig->change_requests }} left)</label>
                                    <textarea class="ix-textarea" id="changes" name="note" rows="3" maxlength="2000" required></textarea>
                                </div>
                                <div class="ix-actions"><button class="ix-btn" type="submit">Ask for changes</button></div>
                            </form>
                        @endif
                        @include('gigs._dispute-form', ['who' => 'business'])
                    @endif

                    @if (in_array($gig->status, ['open', 'awaiting_payment'], true))
                        <form method="post" action="{{ route('gigs.cancel', $gig) }}" data-confirm="Cancel this gig? Nobody has been paid, so nothing is charged." data-confirm-label="Cancel the gig">@csrf<button class="ix-btn ix-btn--ghost ix-btn--sm ix-btn--danger" type="submit">Cancel this gig</button></form>
                    @endif
                </section>
            @endif

            @if ($gig->status === 'disputed' && $gig->dispute && ($manages || $isEarner))
                <section class="ix-gig__act" aria-labelledby="rev-h">
                    <h2 class="ix-h2" id="rev-h">In review</h2>
                    <p>A moderator who is on neither side will decide how the held payment is shared. Nothing moves until then.</p>
                    @php($otherSide = $gig->dispute->opened_by_side === 'business' ? $isEarner : $manages)
                    @if ($otherSide && $gig->dispute->reply === null)
                        <form class="ix-form" method="post" action="{{ route('gigs.dispute.reply', $gig) }}">
                            @csrf
                            <div class="ix-field"><label class="ix-label" for="reply">Your side</label><textarea class="ix-textarea" id="reply" name="reply" rows="4" maxlength="3000" required></textarea></div>
                            <div class="ix-actions"><button class="ix-btn" type="submit">Add your side</button></div>
                        </form>
                    @endif
                </section>
            @endif

            @if ($gig->status === 'completed' && ($manages || $isEarner) && ! $myRating)
                <section class="ix-gig__act" aria-labelledby="rate-h">
                    <h2 class="ix-h2" id="rate-h">Rate {{ $manages ? 'the work' : 'the business' }}</h2>
                    <form class="ix-form" method="post" action="{{ route('gigs.rate', $gig) }}">
                        @csrf
                        <fieldset class="ix-field"><legend class="ix-label">Out of 5</legend>
                            <div class="ix-gig__score">@foreach (range(1, 5) as $n)<label class="ix-check"><input type="radio" name="score" value="{{ $n }}" required> <span>{{ $n }}</span></label>@endforeach</div>
                        </fieldset>
                        <div class="ix-field"><label class="ix-label" for="comment">A short comment (optional)</label><input class="ix-input" id="comment" name="comment" maxlength="500"></div>
                        <div class="ix-actions"><button class="ix-btn" type="submit">Rate</button></div>
                    </form>
                </section>
            @endif

            @auth
                @if (! $manages)
                    <details class="ix-gig__report">
                        <summary>Report this gig</summary>
                        <form class="ix-form" method="post" action="{{ route('gigs.report', $gig) }}">
                            @csrf
                            <div class="ix-field"><label class="ix-label" for="about">What is wrong</label>
                                <select class="ix-select" id="about" name="about">@foreach (\App\Models\GigReport::ABOUT as $k => $w)<option value="{{ $k }}">{{ $w }}</option>@endforeach</select></div>
                            <div class="ix-field"><label class="ix-label" for="reason">Tell the moderators</label><textarea class="ix-textarea" id="reason" name="reason" rows="3" maxlength="2000" required></textarea>
                                <p class="ix-hint">Report anyone who asks you to pay to start, or to be paid outside InfoDot.</p></div>
                            <div class="ix-actions"><button class="ix-btn ix-btn--sm" type="submit">Send report</button></div>
                        </form>
                        @if (! $isEarner)
                            <form method="post" action="{{ route('gigs.block', $gig) }}" data-confirm="Stop seeing {{ $gig->team->name }}'s gigs?" data-confirm-label="Block">@csrf<button class="ix-btn ix-btn--ghost ix-btn--sm" type="submit">Do not show me this business's gigs</button></form>
                        @endif
                    </details>
                @endif
            @endauth
        </div>

        <aside class="ix-detail__rail" id="track" aria-labelledby="track-h">
            @include('gigs._track')
        </aside>
    </div>
</x-app-layout>
