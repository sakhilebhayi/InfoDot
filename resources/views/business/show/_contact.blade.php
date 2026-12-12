                @if ($tel || $email || $website || $links || $mapUrl || $hidden->isNotEmpty())
                    <section class="ix-biz__card">
                        <h2>Reach them</h2>
                        <div class="ix-reach">
                            @if ($tel)<a class="ix-btn ix-btn--primary" href="tel:{{ $tel }}" data-track="{{ route('business.track', [$team, 'call']) }}"><span class="material-symbols-rounded" aria-hidden="true">call</span>Call</a>@endif
                            @if ($email)<a class="ix-btn @unless($tel) ix-btn--primary @endunless" href="mailto:{{ $email }}" data-track="{{ route('business.track', [$team, 'email']) }}"><span class="material-symbols-rounded" aria-hidden="true">mail</span>Email</a>@endif
                            @if ($website)<a class="ix-btn" href="{{ $website }}" rel="noopener nofollow" target="_blank" data-track="{{ route('business.track', [$team, 'website']) }}"><span class="material-symbols-rounded" aria-hidden="true">language</span>Website</a>@endif
                            @if ($mapUrl)<a class="ix-btn" href="{{ $mapUrl }}" rel="noopener nofollow" target="_blank" data-track="{{ route('business.track', [$team, 'map']) }}"><span class="material-symbols-rounded" aria-hidden="true">{{ $addressed ? 'directions' : 'map' }}</span>{{ $addressed ? 'Directions' : 'On the map' }}</a>@endif
                        </div>
                        <dl class="ix-biz__facts">
                            @if ($website)<div><dt>Website</dt><dd><a href="{{ $website }}" rel="noopener nofollow">{{ \Illuminate\Support\Str::limit(preg_replace('#^https?://(www\.)?#', '', $website), 40) }}</a></dd></div>@endif
                            @if ($email)<div><dt>Email</dt><dd><a href="mailto:{{ $email }}">{{ $email }}</a></dd></div>@endif
                            @if ($phone)<div><dt>Phone</dt><dd>{{ $phone }}</dd></div>@endif
                            @if ($addressed)<div><dt>Address</dt><dd>{{ $addressed->publicLine() }}</dd></div>@endif
                            @foreach ($links as $key => $url)
                                <div><dt>{{ \App\Support\Capture\SocialProfile::label($key) }}</dt><dd><a href="{{ $url }}" rel="noopener nofollow">{{ \Illuminate\Support\Str::limit(preg_replace('#^https?://(www\.)?#', '', $url), 40) }}</a></dd></div>
                            @endforeach
                        </dl>
                        @if ($hidden->isNotEmpty())
                            <p class="ix-trust__line">Kept off the page by your choice: {{ mb_strtolower($hidden->implode(', ')) }}. <a href="{{ route('business.edit', $team) }}#contact">Change</a></p>
                        @endif
                    </section>
                @endif
