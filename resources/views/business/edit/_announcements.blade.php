            <section id="announcements" class="ix-settings__sec">
                <h2>Announcements</h2>
                <p class="ix-hint">News for people who look you up: a new branch, a product, holiday hours. Up to five show at once, newest first. Withdrawing one takes it off the page.</p>
                @if ($announcements->isNotEmpty())
                    <ul class="ix-svclist">
                        @foreach ($announcements as $a)
                            <li>
                                <div>
                                    <b>{{ $a->title }}</b>
                                    <p class="ix-hint">{{ $a->publishedOn()->format('j M Y') }}: @if ($a->isShowing())showing{{ $a->ends_at ? ' until '.$a->endsOn()->format('j M Y') : '' }}@else off the page since {{ $a->endsOn()?->format('j M Y') }}@endif</p>
                                </div>
                                @if ($a->isShowing())
                                    <form method="post" action="{{ route('business.announcements.withdraw', [$team, $a]) }}">
                                        @csrf
                                        <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Withdraw</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <form method="post" action="{{ route('business.announcements.store', $team) }}" class="ix-form">
                    @csrf
                    <div class="ix-form__row"><label class="ix-label" for="a_title">Headline</label><input class="ix-input" id="a_title" name="title" minlength="3" maxlength="140" required></div>
                    <div class="ix-form__row"><label class="ix-label" for="a_body">The news</label><textarea class="ix-textarea" id="a_body" name="body" rows="3" minlength="10" maxlength="1500" required></textarea></div>
                    <div class="ix-form__row"><label class="ix-label" for="a_ends">Take it down on <span class="ix-hint">optional</span></label><input class="ix-input" type="date" id="a_ends" name="ends_at" min="{{ \App\Support\Processes\Rhythm::today()->addDay()->toDateString() }}"></div>
                    <button type="submit" class="ix-btn">Publish</button>
                </form>
            </section>
