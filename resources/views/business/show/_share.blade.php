                @if (! $demo && ($public || $canEdit))
                    <section class="ix-biz__card" aria-labelledby="share-h">
                        <h2 id="share-h">{{ $isMember ? 'Send your page to customers' : 'Pass it on' }}</h2>
                        @if ($public)
                            @include('business._share', ['url' => route('business.show', $team), 'say' => $isMember ? 'Find '.$team->name.' on InfoDot:' : 'Have a look at '.$team->name.' on InfoDot:'])
                            @if ($isMember)<p class="ix-trust__line">Anyone with the link can open the page, signed in or not.</p>@endif
                        @else
                            <p class="ix-trust__line">{{ $profile?->visibility === \App\Models\TeamProfile::MEMBERS ? 'Only people signed in to InfoDot can open this page, so a link sent to a customer would ask them to sign in first.' : 'Nobody outside '.$team->name.' can open this page yet, so there is nothing to send.' }} <a href="{{ route('business.edit', $team) }}#directory">Open it to anyone</a></p>
                        @endif
                    </section>
                @endif
